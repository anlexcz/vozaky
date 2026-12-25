<?php
declare(strict_types=1);
namespace Vozaky;

enum Role: string
{
    case Guest = 'guest';
    case User = 'user';
    case Admin = 'admin';
}
