<?php
declare(strict_types=1);
namespace Vozaky;

final class TramStatsCredentials
{
    private const DUMMY = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';

    public function __construct(private \PDO $pdo) {}

    public function verify(string $username, string $password): ?SessionIdentity
    {
        if ($username === '' || strlen($username) > 400 || strlen($password) > 4096) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT id, username, password_hash, role, active FROM users WHERE username = :username LIMIT 1');
        $stmt->execute(['username' => $username]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        $valid = password_verify($password, $row ? (string)$row['password_hash'] : self::DUMMY);
        if (!$valid || !$row || (int)$row['active'] !== 1) return null;
        $role = match ($row['role']) {
            'admin' => Role::Admin,
            'viewer' => Role::User,
            default => null,
        };
        $id = (string)$row['id'];
        if ($role === null || !preg_match('/^[1-9][0-9]*$/D', $id)) return null;
        return new SessionIdentity($role, $id, (string)$row['username']);
    }
}
