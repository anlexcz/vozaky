<?php
declare(strict_types=1);
namespace Vozaky;

final class SessionIdentity
{
    public function __construct(public readonly Role $role,public readonly ?string $id=null,public readonly ?string $username=null){}
}
