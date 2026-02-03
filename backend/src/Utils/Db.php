<?php
declare(strict_types=1);

namespace Src\Utils;

use PDO;

class Db
{
    public static function getConnection(): PDO
    {
        $config = require __DIR__ . '/../config.php';
        $db = $config['db'];

        return new PDO(
            "mysql:host={$db['host']};port={$db['port']};dbname={$db['dbname']}",
            $db['user'],
            $db['pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
    }
}
