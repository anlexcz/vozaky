<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/bootstrap.php';
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
http_response_code(503);
echo '<!doctype html><html lang="cs"><meta charset="utf-8"><title>Vozáky 1.0</title><h1>Vozáky 1.0</h1><p>Aplikace je ve vývoji.</p></html>';
