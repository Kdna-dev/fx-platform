<?php
require_once __DIR__ . '/src/WebSocket/Frame.php';
require_once __DIR__ . '/src/WebSocket/Server.php';
require_once __DIR__ . '/src/Market/PriceStore.php';
require_once __DIR__ . '/src/Market/PriceGenerator.php';
require_once __DIR__ . '/src/Market/BatchingEngine.php';

use Src\WebSocket\Server;

$server = new Server(9000);
$server->run();
