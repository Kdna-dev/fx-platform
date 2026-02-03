<?php 
session_start(); 
if (!isset($_SESSION['user'])) { 
    header('Location: index.php'); 
    exit; 
} 
?>
<!DOCTYPE html>
<html>
<head>
    <title>Dashboard Market - Neix Platform</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f0f2f5; padding: 20px; margin: 0; }
        main { flex: 3; }
        .market-table { width: 100%; border-collapse: collapse; background: white; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); overflow: hidden; }
        .market-table th { background: #343a40; color: white; padding: 15px; text-align: left; }
        .market-table td { padding: 12px 15px; border-bottom: 1px solid #eee; transition: background 0.2s; }
        .up { color: #28a745; font-weight: bold; }
        .down { color: #dc3545; font-weight: bold; }
        .price { font-family: 'Courier New', monospace; font-size: 1.1em; }
        .small-label { font-size: 0.8em; color: #666; }
        
        aside { flex: 1; background: #fff; border-left: 2px solid #ddd; padding: 15px; height: 90vh; overflow-y: auto; border-radius: 8px; }
        .notification { padding: 10px; margin-bottom: 8px; border-radius: 4px; color: white; animation: fadeIn 0.3s; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: translateY(0); } }

        #config-modal { display:none; position:fixed; top:50%; left:50%; transform:translate(-50%,-50%); background:white; padding:25px; box-shadow: 0 0 20px rgba(0,0,0,0.3); z-index:1000; border-radius:12px; width: 300px; }
        .modal-overlay { display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:999; }
        input, select { width: 100%; padding: 8px; margin: 10px 0; border: 1px solid #ccc; border-radius: 4px; }

        /* Animaciones de destello */
        .flash-green { animation: flashGreen 0.8s; }
        .flash-red { animation: flashRed 0.8s; }

        @keyframes flashGreen {
            from { background-color: rgba(40, 167, 69, 0.25); }
            to { background-color: transparent; }
        }

        @keyframes flashRed {
            from { background-color: rgba(220, 53, 69, 0.25); }
            to { background-color: transparent; }
        }

        .market-table td { transition: color 0.3s ease; }
    </style>
</head>
<body style="display: flex; gap: 20px;">
    
    <div id="modal-overlay" class="modal-overlay" onclick="closeModal()"></div>

    <main>
        <div style="display: flex; justify-content: space-between; align-items: center;">
            <h1>Mercado en Vivo: <?= htmlspecialchars($_SESSION['user']) ?></h1>
            <button id="btn-sync" onclick="syncAllConfigs()" style="padding: 12px 24px; background: #007bff; color: white; border: none; border-radius: 5px; cursor: pointer; font-weight: bold;">
                Sincronizar Alertas con Servidor
            </button>
        </div>

        <table class="market-table">
            <thead>
                <tr>
                    <th>Instrumento</th>
                    <th>Bid / Ask</th>
                    <th>Max / Min</th>
                    <th>Cambio</th>
                    <th>% Diario</th>
                    <th>Hora</th>
                    <th>Acción</th> 
                </tr>
            </thead>
            <tbody id="market-body"></tbody>
        </table>
        <p><a href="logout.php" style="color: #666;">Cerrar Sesión</a></p>
    </main>

    <aside>
        <h3>Centro de Notificaciones</h3>
        <div id="notifications-stack"></div>
    </aside>

    <div id="config-modal">
        <h4 id="modal-title" style="margin-top:0;">Configurar</h4>
        <p style="font-size: 0.85em; color: #555;">Ref. Actual: <strong id="ref-price-display"></strong></p>
        
        <label>Precio Objetivo:</label>
        <select id="price-condition">
            <option value="above">Sube hasta</option>
            <option value="below">Baja hasta</option>
        </select>
        <input type="number" id="target-price" step="0.0001" placeholder="Ej: 1.1050">

        <label>% Movimiento (Opcional):</label>
        <select id="pct-condition">
            <option value="increase">Sube un %</option>
            <option value="decrease">Baja un %</option>
        </select>
        <input type="number" id="target-pct" step="0.01" placeholder="Ej: 0.5">

        <div style="display: flex; gap: 10px; margin-top: 10px;">
            <button onclick="saveConfig()" style="flex:1; background: #28a745; color: white; border: none; padding: 10px; border-radius: 4px; cursor:pointer;">Aceptar</button>
            <button onclick="closeModal()" style="flex:1; background: #6c757d; color: white; border: none; padding: 10px; border-radius: 4px; cursor:pointer;">Cancelar</button>
        </div>
    </div>

    <script>
    const ws = new WebSocket("ws://localhost:9000");
    const body = document.getElementById('market-body');
    const prices = {};
    let activeConfigs = {};
    let currentSelectedSymbol = null;
    let currentRefPrice = 0;

    // --- LOGICA DE WEBSOCKET ---
    ws.onmessage = (event) => {
        try {
            const msg = JSON.parse(event.data);

            switch(msg.type) {
                case 'initial_configs':
                    activeConfigs = (msg.payload && !Array.isArray(msg.payload)) ? msg.payload : {};
                    const symbolsLoaded = Object.keys(activeConfigs);

                    if (symbolsLoaded.length > 0) {
                        symbolsLoaded.forEach(symbol => {
                            const config = activeConfigs[symbol];
                            const icon = config.priceCondition === 'above' ? '📈' : '📉';
                            const alertColor = config.priceCondition === 'above' ? 'green' : 'red';
                            const detailedMsg = `${icon} ${symbol}, precio objetivo ${config.targetPrice}`;
                            
                            addNotification(detailedMsg, alertColor);
                            markRowAsActive(symbol);
                        });
                    }
                    break;
                case 'fast':
                    updateMarketData(msg.data);
                    break;
                case 'batch':
                    Object.values(msg.data).forEach(item => updateMarketData(item));
                    break;
                case 'config_ack':
                    addNotification(msg.message, 'green');
                    break;
                case 'server_notification':
                    addNotification(msg.message, msg.style);
                    break;
                case 'error':
                    addNotification(msg.message, 'red');
                    break;
            }
        } catch (e) {
            console.error("Error procesando mensaje:", e);
        }
    };

    ws.onopen = () => {
        console.log("Conectado. Solicitando alertas previas...");
        ws.send(JSON.stringify({
            type: "get_initial_configs",
            user: "<?= $_SESSION['user'] ?>"
        }));
    };

    // --- LOGICA DE LAS ROWS ---
    function markRowAsActive(symbol) {
        const row = document.getElementById(`row-${symbol}`);
        if (row) {
            const btn = row.querySelector('button');
            if (btn) {
                btn.style.background = '#ffc107';
                btn.style.color = '#000';
                btn.innerHTML = '🔔';
                btn.title = `Vigilando ${symbol}`;
            }
        }
    }

    function updateMarketData(d) {
        if (!d || !d.instrument) return;
        
        let row = document.getElementById(`row-${d.instrument}`);
        const oldPrice = prices[d.instrument] ? parseFloat(prices[d.instrument].bid) : null;
        const newPrice = parseFloat(d.bid);

        prices[d.instrument] = d;
        
        if (!row) {
            row = document.createElement('tr');
            row.id = `row-${d.instrument}`;
            body.appendChild(row);
        }

        // --- LÓGICA DE DESTELLO ---
        if (oldPrice !== null && oldPrice !== newPrice) {
            row.classList.remove('flash-green', 'flash-red');
            void row.offsetWidth; 

            if (newPrice > oldPrice) {
                row.classList.add('flash-green');
            } else {
                row.classList.add('flash-red');
            }
        }

        const colorClass = d.chg >= 0 ? 'up' : 'down';
        const arrow = d.chg >= 0 ? '▲' : '▼';

        row.innerHTML = `
            <td><strong>${d.instrument}</strong></td>
            <td class="price">${d.bid}<br><span class="small-label">A: ${d.ask}</span></td>
            <td><span class="up">${d.high}</span><br><span class="down">${d.low}</span></td>
            <td class="${colorClass}">${arrow} ${d.chg}</td>
            <td class="${colorClass}">${d.chg_pct}%</td>
            <td><small>${d.time}</small></td>
            <td><button onclick="openConfig('${d.instrument}')" style="cursor:pointer; border-radius:4px; border:1px solid #ddd; padding:4px 8px;">⚙️</button></td>
        `;

        if (activeConfigs[d.instrument]) {
            markRowAsActive(d.instrument);
        }
    }

    // --- LOGICA DE CONFIGURACIÓN ---
    function openConfig(symbol) {
        if (!prices[symbol]) return;
        currentSelectedSymbol = symbol;
        currentRefPrice = parseFloat(prices[symbol].bid); 
        
        document.getElementById('modal-title').innerText = `Configurar ${symbol}`;
        document.getElementById('ref-price-display').innerText = currentRefPrice;
        document.getElementById('config-modal').style.display = 'block';
        document.getElementById('modal-overlay').style.display = 'block';
    }

    function saveConfig() {
        const config = {
            symbol: currentSelectedSymbol,
            refPrice: currentRefPrice,
            targetPrice: document.getElementById('target-price').value,
            priceCondition: document.getElementById('price-condition').value,
            targetPct: document.getElementById('target-pct').value,
            pctCondition: document.getElementById('pct-condition').value
        };
        
        activeConfigs[currentSelectedSymbol] = config;
        addNotification(`Configuración local para ${currentSelectedSymbol} lista. Recuerda sincronizar.`, 'info');
        closeModal();
    }

    function syncAllConfigs() {
        const keys = Object.keys(activeConfigs);
        if (keys.length === 0) {
            addNotification("No hay configuraciones para sincronizar.", "red");
            return;
        }

        const dataToSend = {
            type: "config_sync",
            user: "<?= $_SESSION['user'] ?>",
            payload: activeConfigs
        };
        ws.send(JSON.stringify(dataToSend));
        
        addNotification(`Sincronizando ${keys.length} alertas...`, "info");
    }

    // --- UTILIDADES UI ---
    function closeModal() {
        document.getElementById('config-modal').style.display = 'none';
        document.getElementById('modal-overlay').style.display = 'none';
        currentSelectedSymbol = null;
    }

    function addNotification(msg, type) {
        const stack = document.getElementById('notifications-stack');
        const note = document.createElement('div');
        note.className = 'notification';
        
        const colors = {
            green: '#28a745',
            red: '#dc3545',
            info: '#17a2b8'
        };

        note.style.background = colors[type] || colors.info;
        note.innerHTML = `<small>${new Date().toLocaleTimeString()}</small><br>${msg}`;
        
        stack.prepend(note);
        if (stack.childNodes.length > 8) stack.removeChild(stack.lastChild);
    }
    </script>
</body>
</html>