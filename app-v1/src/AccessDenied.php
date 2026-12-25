<?php
declare(strict_types=1);
namespace Vozaky;

final class AccessDenied extends \RuntimeException
{
    public function __construct() {parent::__construct('Přístup odepřen.');}
}
