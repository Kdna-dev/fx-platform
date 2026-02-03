<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/../src/Utils/Db.php';
require_once __DIR__ . '/../src/Auth/AuthService.php';
require_once __DIR__ . '/../src/config.php';

use Src\Auth\AuthService;

$auth = new AuthService();

if ($auth->login($_POST['username'], $_POST['password'])) {
    header('Location: dashboard.php');
    exit;
}

echo "Login incorrecto";
