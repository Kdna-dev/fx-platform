<?php
declare(strict_types=1);

namespace Src\Auth;

use Src\Utils\Db;
use PDO;

class AuthService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Db::getConnection();
    }

    public function login(string $username, string $password): bool
    {
        $stmt = $this->db->prepare("SELECT * FROM users WHERE username = :u");
        $stmt->execute(['u' => $username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            return false;
        }

        if ($password !== $user['password']) {
            return false;
        }

        $_SESSION['user'] = $user['username'];
        return true;
    }

    public function isLogged(): bool
    {
        return isset($_SESSION['user']);
    }

    public function logout(): void
    {
        session_destroy();
    }
}
