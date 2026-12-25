<?php
declare(strict_types=1);
use Vozaky\{StoragePaths,Storage,Catalog,Role,SessionIdentity,AdminApi,AdminHttp};

if (!defined('VOZAKY_LOCAL_DEV') || VOZAKY_LOCAL_DEV !== true ||
    !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true) ||
    ($_SERVER['HTTP_HOST'] ?? '') !== 'vozaky.local') {
    http_response_code(403); exit;
}
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
$admin = dirname(__DIR__).'/admin';
$asset = $_GET['asset'] ?? null;
if ($asset !== null) {
    if (!is_string($asset) || !in_array($asset,['admin.css','admin.mjs','http.mjs','import.mjs','catalog.mjs','detail.mjs','local-bootstrap.mjs'],true)) {
        http_response_code(404); exit;
    }
    header('Content-Type: '.($asset === 'admin.css' ? 'text/css' : 'text/javascript').'; charset=utf-8');
    if ($asset === 'local-bootstrap.mjs') {
        echo "import {startAdmin} from './http.mjs'; startAdmin(document.querySelector('#admin-root'), './?api=1', document.querySelector('meta[name=csrf]').content);";
    } else readfile($admin.'/'.$asset);
    exit;
}
require dirname(__DIR__).'/vendor/autoload.php';
session_name('VOZAKY_LOCAL_DEV');
session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Strict','use_strict_mode'=>true]);
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
if (isset($_GET['api'])) {
    $paths = new StoragePaths(VOZAKY_LOCAL_STORAGE, VOZAKY_LOCAL_PUBLIC);
    $http = new AdminHttp(new AdminApi(new Storage($paths),new Catalog($paths)));
    $headers = ['origin'=>$_SERVER['HTTP_ORIGIN']??'', 'x-csrf-token'=>$_SERVER['HTTP_X_CSRF_TOKEN']??'', 'content-type'=>$_SERVER['CONTENT_TYPE']??''];
    $raw = file_get_contents('php://input',false,null,0,48*1024*1024+65537);
    $r = $http->handle(new SessionIdentity(Role::Admin,'local-dev','local-dev'),$_SERVER['REQUEST_METHOD'],$_GET,$headers,$raw ?: '', 'http://vozaky.local',$_SESSION['csrf']);
    http_response_code($r['status']);
    foreach($r['headers'] as $k=>$v) header($k.': '.$v);
    echo json_encode($r['body'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE); exit;
}
$html = file_get_contents($admin.'/index.html');
$html = str_replace('</head>','<meta name="csrf" content="'.htmlspecialchars($_SESSION['csrf'],ENT_QUOTES).'"></head>',$html);
$html = str_replace('</body>','<script type="module" src="./local-bootstrap.mjs"></script></body>',$html);
header('Content-Type: text/html; charset=utf-8');
echo $html;
