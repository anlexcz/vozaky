<?php
declare(strict_types=1);
header_remove('X-Powered-By');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['HTTP_HOST'] ?? '') !== 'vozaky.anlex.cz') {
    http_response_code(400); exit;
}
if (!in_array(strtolower((string)($_SERVER['HTTPS'] ?? '')), ['on','1'], true)) {
    http_response_code(403); exit;
}
header('Strict-Transport-Security: max-age=31536000');
try {
    $file = getenv('VOZAKY_PRODUCTION_CONFIG');
    if (!$file || !is_file($file)) throw new RuntimeException('Configuration unavailable');
    $file = realpath($file);
    $publicRoot = realpath(__DIR__);
    $private = static fn(string $p): bool => $p !== $publicRoot && !str_starts_with($p,$publicRoot.DIRECTORY_SEPARATOR);
    if (!$file || !$private($file)) throw new RuntimeException('Invalid configuration location');
    $config = require $file;
    $storageRoot = realpath($config['storage'] ?? '');
    $credentialsFile = realpath($config['credentials'] ?? '');
    if (!$storageRoot || !$credentialsFile || !$private($storageRoot) || !$private($credentialsFile)
        || str_starts_with($publicRoot,$storageRoot.DIRECTORY_SEPARATOR)
        || !is_dir($storageRoot.'/sessions') || !is_dir($storageRoot.'/auth')
        || !is_file($credentialsFile)) throw new RuntimeException('Invalid private paths');
    require dirname(__DIR__).'/vendor/autoload.php';
    new Vozaky\StoragePaths($storageRoot,$publicRoot);
} catch (Throwable $e) {
    http_response_code(503); echo 'Aplikace je nedostupná.'; exit;
}
$origin = 'https://vozaky.anlex.cz';
$secureCookies = true;
require dirname(__DIR__).'/src/web.php';
