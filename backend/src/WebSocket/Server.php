<?php
declare(strict_types=1);

namespace Src\WebSocket;

use Src\Market\PriceGenerator;
use Src\Market\PriceStore;
use Src\Market\BatchingEngine;
use PDO;
use PDOException;

class Server
{
    private $master;
    private array $clients = [];
    private array $userAlerts = [];
    private array $userSockets = [];

    public function __construct(int $port)
    {
        $this->master = socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
        socket_set_option($this->master, SOL_SOCKET, SO_REUSEADDR, 1);
        socket_bind($this->master, '0.0.0.0', $port);
        socket_listen($this->master);

        echo "WebSocket escuchando en puerto $port\n";
    }
    
    /**
     * Busca en DB las alertas de UN usuario específico y las sube a memoria
     */
    private function loadUserConfigs(string $username): array
    {
        try {
            $pdo = new PDO("mysql:host=db;dbname=fx_platform", "root", "root");
            $sql = "SELECT ic.symbol, ic.reference_price as refPrice, 
                           ic.target_price as targetPrice, ic.price_condition as priceCondition,
                           ic.target_pct as targetPct, ic.pct_condition as pctCondition
                    FROM instrument_configs ic
                    JOIN users u ON ic.user_id = u.id
                    WHERE u.username = ? AND ic.is_triggered = 0";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$username]);
            $configs = $stmt->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);

            $this->userAlerts[$username] = $configs;
            
            return $configs;
        } catch (PDOException $e) {
            echo "Error cargando alertas para $username: " . $e->getMessage() . "\n";
            return [];
        }
    }

    private function loadInitialConfigs()
    {
        $maxRetries = 5;
        $retryCount = 0;

        while ($retryCount < $maxRetries) {
            try {
                $pdo = new \PDO("mysql:host=db;dbname=fx_platform", "root", "root");
                $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

                // Filtro por is_triggered = 0
                $sql = "SELECT u.username, ic.symbol, ic.reference_price as refPrice, 
                            ic.target_price as targetPrice, ic.price_condition as priceCondition,
                            ic.target_pct as targetPct, ic.pct_condition as pctCondition
                        FROM instrument_configs ic
                        JOIN users u ON ic.user_id = u.id
                        WHERE ic.is_triggered = 0";
                
                $stmt = $pdo->query($sql);
                $configs = $stmt->fetchAll(\PDO::FETCH_ASSOC);
    
                foreach ($configs as $row) {
                    $user = $row['username'];
                    $symbol = $row['symbol'];
                    unset($row['username'], $row['symbol']);
                    $this->userAlerts[$user][$symbol] = $row;
                }
                echo "[SISTEMA] Se cargaron " . count($configs) . " alertas pendientes desde la DB.\n";
                return;
            } catch (\PDOException $e) {
                $retryCount++;
                echo "[SISTEMA] Error cargando alertas: " . $e->getMessage() . "\n";
                sleep(3);
            }
        }
        echo "[SISTEMA] No se pudo conectar a la DB tras $maxRetries intentos.\n";
    }

    public function run(): void
    {
        $priceStore = new PriceStore();
        $generator = new PriceGenerator();
        $engine = new BatchingEngine($priceStore);
        
        echo "Servidor en marcha...\n";

        $this->loadInitialConfigs();

        while (true) {
            $read = array_merge([$this->master], $this->clients);
            socket_select($read, $write, $except, 0, 50000);

            // 2. GESTIÓN DE CLIENTES
            if (in_array($this->master, $read)) {
                $client = socket_accept($this->master);
                $this->handshake($client);
                $this->clients[] = $client;
                echo "Nuevo cliente conectado\n";
            }

            foreach ($this->clients as $key => $client) {
                if (in_array($client, $read)) {
                    $bytes = @socket_recv($client, $buffer, 2048, 0);
                    
                    if ($bytes <= 0) {
                        foreach ($this->userSockets as $uname => $s) {
                            if ($s === $client) {
                                unset($this->userSockets[$uname]);
                                echo "Limpiando sesión de: $uname\n";
                                break;
                            }
                        }
                        unset($this->clients[$key]);
                        socket_close($client);
                        continue;
                    }

                    $payload = Frame::decode($buffer);
                    $msg = json_decode($payload, true); 

                    // Log del usuario
                    if (isset($msg['type']) && $msg['type'] === 'get_initial_configs') {
                        $username = $msg['user'];
                        $this->userSockets[$username] = $client;
                        echo "Cargando alertas para: $username...";
                        
                        $userConfigs = $this->loadUserConfigs($username);
                        $initMsg = json_encode([
                            'type' => 'initial_configs',
                            'payload' => $userConfigs
                        ]);
                        @socket_write($client, Frame::encode($initMsg));
                        echo " [ENVIADO]\n";
                    }

                    if (isset($msg['type']) && $msg['type'] === 'config_sync') {
                        $this->handleSync($msg, $client);
                    }
                }
            }

            for ($i = 0; $i < 20; $i++) {
                $data = $generator->tick($priceStore->getAll());
                $priceStore->set($data['instrument'], $data); 
                
                $this->checkAlerts($data);

                // Envío Fast Path
                $fast = $engine->onTick($data['instrument'], (float)$data['bid']);
                if ($fast !== null) {
                    $msg = json_encode(['type' => 'fast', 'data' => $data]);
                    foreach ($this->clients as $c) { @socket_write($c, Frame::encode($msg)); }
                }
            }

            if ($engine->shouldFlush()) {
                $batchSymbols = $engine->flush();
                if (!empty($batchSymbols)) {
                    $batchData = [];
                    foreach ($batchSymbols as $sym => $lp) { $batchData[$sym] = $priceStore->get($sym); }
                    $msg = json_encode(['type' => 'batch', 'data' => $batchData]);
                    foreach ($this->clients as $c) { @socket_write($c, Frame::encode($msg)); }
                }
            }
            usleep(100000);
        }
    }

    private function checkAlerts(array $data): void
    {
        $symbol = $data['instrument'];
        $bid = (float)$data['bid'];

        foreach ($this->userAlerts as $username => $configs) {
            if (isset($configs[$symbol])) {
                $conf = $configs[$symbol];
                $triggered = false;

                // Verificación de condición de precio
                if ($conf['priceCondition'] === 'above' && $bid >= (float)$conf['targetPrice']) {
                    $triggered = true;
                } elseif ($conf['priceCondition'] === 'below' && $bid <= (float)$conf['targetPrice']) {
                    $triggered = true;
                }

                if ($triggered) {
                    echo "\n[ALERTA] $username | $symbol a $bid ({$conf['priceCondition']})";

                    // Notificar a todos los clientes conectados
                    $alertMsg = json_encode([
                        'type' => 'server_notification',
                        'message' => "🎯 $symbol llegó a $bid",
                        'style' => $conf['priceCondition'] === 'above' ? 'green' : 'red'
                    ]);
                    
                    if (isset($this->userSockets[$username])) {
                        $targetSocket = $this->userSockets[$username];
                        @socket_write($targetSocket, Frame::encode($alertMsg));
                    }

                    $this->markAlertAsTriggered($username, $symbol);
                    unset($this->userAlerts[$username][$symbol]);
                }
            }
        }
    }

    private function markAlertAsTriggered(string $user, string $symbol): void
    {
        try {
            $pdo = new PDO("mysql:host=db;dbname=fx_platform", "root", "root");
            $stmt = $pdo->prepare("
                UPDATE instrument_configs ic
                JOIN users u ON ic.user_id = u.id
                SET ic.is_triggered = 1
                WHERE u.username = ? AND ic.symbol = ?
            ");
            $stmt->execute([$user, $symbol]);
            echo " | DB Sincronizada (is_triggered=1)";
        } catch (PDOException $e) {
            echo " | Error actualizando DB: " . $e->getMessage();
        }
    }

    private function handleSync(array $msg, $client): void
    {
        try {
            $pdo = new PDO("mysql:host=db;dbname=fx_platform", "root", "root");
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            
            $stmtUser = $pdo->prepare("SELECT id FROM users WHERE username = ?");
            $stmtUser->execute([$msg['user']]);
            $userId = $stmtUser->fetchColumn();

            if ($userId) {
                $payload = $msg['payload'] ?? [];

                $sql = "INSERT INTO instrument_configs 
                        (user_id, symbol, reference_price, target_price, price_condition, target_pct, pct_condition, is_triggered) 
                        VALUES (:uid, :sym, :ref, :t_price, :p_cond, :t_pct, :pct_cond, 0)
                        ON DUPLICATE KEY UPDATE 
                        reference_price = VALUES(reference_price),
                        target_price = VALUES(target_price),
                        price_condition = VALUES(price_condition),
                        is_triggered = 0";
                
                $stmt = $pdo->prepare($sql);
                $savedCount = 0;

                foreach ($payload as $symbol => $config) {
                    // Forzamos la conversión a float para asegurar que no viajen strings vacíos
                    $tPrice = !empty($config['targetPrice']) ? (float)$config['targetPrice'] : null;
                    $refPrice = !empty($config['refPrice']) ? (float)$config['refPrice'] : 0;

                    if ($tPrice === null) {
                        continue;
                    }

                    $stmt->execute([
                        ':uid'      => $userId,
                        ':sym'      => $symbol,
                        ':ref'      => $refPrice,
                        ':t_price'  => $tPrice,
                        ':p_cond'   => $config['priceCondition'] ?? 'above',
                        ':t_pct'    => !empty($config['targetPct']) ? (float)$config['targetPct'] : null,
                        ':pct_cond' => $config['pctCondition'] ?? 'increase'
                    ]);
                    $savedCount++;
                }
                
                // Actualizamos la memoria del servidor para que el motor de precios las use ya mismo
                $this->userAlerts[$msg['user']] = $payload;

                echo "\n [SYNC COMPLETO] $savedCount alertas en DB.";
                $ack = json_encode(['type' => 'config_ack', 'message' => "Sincronizadas $savedCount alertas."]);
                @socket_write($client, Frame::encode($ack));
            }
        } catch (PDOException $e) {
            echo "\n [ERROR SQL] " . $e->getMessage();
        }
    }

    private function handshake($client): void
    {
        socket_recv($client, $request, 2048, 0);

        preg_match("/Sec-WebSocket-Key: (.*)\r\n/", $request, $matches);
        $key = trim($matches[1]);

        $accept = base64_encode(pack(
            'H*',
            sha1($key . '258EAFA5-E914-47DA-95CA-C5AB0DC85B11')
        ));

        $response = "HTTP/1.1 101 Switching Protocols\r\n" .
            "Upgrade: websocket\r\n" .
            "Connection: Upgrade\r\n" .
            "Sec-WebSocket-Accept: $accept\r\n\r\n";

        socket_write($client, $response);
    }
}
