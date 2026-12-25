<?php
declare(strict_types=1);
// Copy outside the public document root; never commit actual credentials.
return [
    'dsn' => 'mysql:host=localhost;dbname=REPLACE_DATABASE;charset=utf8mb4',
    'username' => 'REPLACE_READ_ONLY_USER',
    'password' => 'REPLACE_PASSWORD',
];
