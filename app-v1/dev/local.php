<?php
declare(strict_types=1);
use Vozaky\{StoragePaths,Storage,Catalog,Role,SessionIdentity,AdminApi,AdminHttp,TramStatsCredentials,AccountSession};

if (!defined('VOZAKY_LOCAL_DEV') || VOZAKY_LOCAL_DEV !== true ||
    !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true) ||
    ($_SERVER['HTTP_HOST'] ?? '') !== 'vozaky.local') {
    http_response_code(403); exit;
}
$storageRoot = VOZAKY_LOCAL_STORAGE;
$publicRoot = VOZAKY_LOCAL_PUBLIC;
$credentialsFile = dirname($storageRoot).'/config/tramstats.php';
$origin = 'http://vozaky.local';
$secureCookies = false;
require dirname(__DIR__).'/src/web.php';
