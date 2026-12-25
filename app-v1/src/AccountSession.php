<?php
declare(strict_types=1);
namespace Vozaky;

final class AccountSession
{
    public function __construct(private \PDO $pdo) {}

    private function account(string $id): array|false
    {
        $stmt = $this->pdo->prepare('SELECT id, username, password_hash, role, active FROM users WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch(\PDO::FETCH_ASSOC);
    }

    public function begin(SessionIdentity $identity, string $password, int $now): array
    {
        $row = $this->account($identity->id ?? '');
        if (!$row || (int)$row['active'] !== 1 || !password_verify($password, $row['password_hash'])) {
            throw new \RuntimeException('Account changed during login');
        }
        return ['uid'=>$identity->id,'issued'=>$now,'last'=>$now,
            'fingerprint'=>hash('sha256',$row['password_hash']),'csrf'=>bin2hex(random_bytes(32))];
    }

    public function resolve(array &$session, int $now): SessionIdentity
    {
        if (!isset($session['uid'])) return new SessionIdentity(Role::Guest);
        $issued = $session['issued'] ?? null;
        $last = $session['last'] ?? null;
        if (is_string($session['uid']) && is_int($issued) && is_int($last)
            && $issued <= $last && $last <= $now && $now-$issued < 43200 && $now-$last < 3600
            && is_string($session['fingerprint'] ?? null)) {
            $row = $this->account($session['uid']);
            if ($row && (int)$row['active'] === 1 && hash_equals($session['fingerprint'],hash('sha256',$row['password_hash']))) {
                $role = match($row['role']) {'admin'=>Role::Admin,'viewer'=>Role::User,default=>null};
                if ($role !== null) {
                    $session['last']=$now;
                    return new SessionIdentity($role,(string)$row['id'],$row['username']);
                }
            }
        }
        $session=['csrf'=>bin2hex(random_bytes(32))];
        return new SessionIdentity(Role::Guest);
    }
}
