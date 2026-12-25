<?php
declare(strict_types=1);
namespace Vozaky;

final class TramStatsSessionLookup implements SessionLookup
{
    public function __construct(private \PDO $db) {}
    public function find(string $hash): ?array
    {
        $q=$this->db->prepare('SELECT u.id,u.username,u.role FROM user_sessions s JOIN users u ON u.id=s.user_id WHERE s.token_hash=? AND s.expires_at>UTC_TIMESTAMP() AND u.active=1');
        $q->execute([$hash]);
        $row=$q->fetch(\PDO::FETCH_ASSOC);
        return $row===false?null:$row;
    }
}
