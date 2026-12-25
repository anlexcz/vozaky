<?php
declare(strict_types=1);
namespace Vozaky;

interface SessionLookup
{
    /** Return an active, unexpired TramStats account for a SHA-256 token hash. */
    public function find(string $hash): ?array;
}
