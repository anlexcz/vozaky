<?php
declare(strict_types=1);
namespace Vozaky;

/** Roles must originate from trusted server-side authentication, never request parameters. */
final class AccessPolicy
{
    public function canView(Role $role, bool $public): bool
    {
        return $public || $role !== Role::Guest;
    }

    public function allows(Role $role, string $permission): bool
    {
        return match ($permission) {
            'personal', 'breaks', 'notes' => $role !== Role::Guest,
            'kilometers', 'import', 'update', 'delete', 'publish', 'graphics', 'raw', 'storage_diagnostics' => $role === Role::Admin,
            default => false,
        };
    }

    public function requirePermission(Role $role, string $permission): void
    {
        if (!$this->allows($role,$permission)) throw new AccessDenied();
    }
}
