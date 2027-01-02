<?php
declare(strict_types=1);
use Vozaky\{StoragePaths,Storage,Catalog,Role,SessionIdentity,AdminApi,AdminHttp,TramStatsCredentials,AccountSession};

header_remove('X-Powered-By');
header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');
if ($secureCookies) header('Strict-Transport-Security: max-age=31536000');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
$admin = dirname(__DIR__).'/admin';
$asset = $_GET['asset'] ?? null;
if ($asset !== null) {
    if (is_string($asset) && in_array($asset,['adapter.mjs','model.js','layout.js','renderer.js','preferences.js'],true)) {
        header('Content-Type: text/javascript; charset=utf-8');
        readfile(dirname(__DIR__).'/graphics/'.$asset); exit;
    }
    $fonts = ['Barlow-Regular.ttf','Barlow-SemiBold.ttf','Barlow-Bold.ttf','BebasNeue-Regular.ttf'];
    if (is_string($asset) && in_array($asset,$fonts,true)) {
        $file = dirname(__DIR__).'/fonts/'.$asset;
        if (!is_file($file)) { http_response_code(404); exit; }
        header('Content-Type: font/ttf');
        readfile($file); exit;
    }
    if (!is_string($asset) || !in_array($asset,['design.css','admin.css','timetable.css','timetable-scroll.js','admin.mjs','http.mjs','import.mjs','catalog.mjs','detail.mjs','local-bootstrap.mjs'],true)) {
        http_response_code(404); exit;
    }
    header('Content-Type: '.(in_array($asset,['design.css','admin.css','timetable.css'],true) ? 'text/css' : 'text/javascript').'; charset=utf-8');
    if ($asset === 'local-bootstrap.mjs') {
        echo "import {startAdmin} from './http.mjs'; startAdmin(document.querySelector('#admin-root'), '/?api=1', document.querySelector('meta[name=csrf]').content);";
    } elseif ($asset === 'design.css') readfile(dirname(__DIR__).'/viewer/design.css');
    elseif ($asset === 'timetable.css') readfile(dirname(__DIR__).'/viewer/timetable.css');
    elseif ($asset === 'timetable-scroll.js') readfile(dirname(__DIR__).'/viewer/timetable-scroll.js');
    else readfile($admin.'/'.$asset);
    exit;
}
require dirname(__DIR__).'/vendor/autoload.php';
// Private defaults for newly created session and authentication files.
if (PHP_OS_FAMILY !== 'Windows') umask(0077);
foreach (['sessions','auth'] as $privateDir) {
    $dirPath = $storageRoot.DIRECTORY_SEPARATOR.$privateDir;
    if (is_link($dirPath) || !is_dir($dirPath) || realpath($dirPath) !== realpath($storageRoot).DIRECTORY_SEPARATOR.$privateDir) {
        http_response_code(503); echo 'Úložiště autentizace je nedostupné.'; exit;
    }
}
session_name('vozaky_session');
session_save_path($storageRoot.'/sessions');
if (!@session_start(['cookie_secure'=>$secureCookies,'cookie_httponly'=>true,'cookie_samesite'=>'Strict','use_strict_mode'=>true,'use_only_cookies'=>true,'cookie_path'=>'/','gc_maxlifetime'=>43200])) {
    http_response_code(503); echo 'Relace je nedostupná.'; exit;
}

$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$identity = new SessionIdentity(Role::Guest);
$error = '';
try {
    // Logout must not depend on the account database.
    if (!isset($_GET['api']) && $_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='logout') {
        if (($_SERVER['HTTP_ORIGIN']??'') !== $origin || !is_string($_POST['csrf']??null) || !hash_equals($_SESSION['csrf'],$_POST['csrf'])) { http_response_code(403); exit; }
        $_SESSION=[];
        $destroyed = session_destroy();
        setcookie(session_name(),'', ['expires'=>time()-3600,'path'=>'/','secure'=>$secureCookies,'httponly'=>true,'samesite'=>'Strict']);
        if (!$destroyed) throw new RuntimeException('Session destruction failed');
        header('Location: /',true,303); exit;
    }
    $config = require $credentialsFile;
    $pdo = new PDO($config['dsn'],$config['username'],$config['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    $sessions = new AccountSession($pdo);
    $hadAccount = isset($_SESSION['uid']);
    $identity = $sessions->resolve($_SESSION,time());
    if ($hadAccount && $identity->role === Role::Guest) {
        if (!session_regenerate_id(true)) {
            $_SESSION=[];
            session_destroy();
            throw new RuntimeException('Session rotation failed');
        }
    }
    if (!isset($_GET['api']) && $_SERVER['REQUEST_METHOD']==='POST') {
        if (($_SERVER['HTTP_ORIGIN']??'') !== $origin || !is_string($_POST['csrf']??null) || !hash_equals($_SESSION['csrf'],$_POST['csrf'])) { http_response_code(403); exit; }
        if (($_POST['action']??'')==='login') {
            $username = $_POST['username'] ?? null;
            $password = $_POST['password'] ?? null;
            if (!is_string($username) || !is_string($password) || $username === '' || strlen($username)>400 || strlen($password)>4096) {
                http_response_code(400); exit;
            }
            // Resolve aliases using exactly the same database comparison as authentication.
            $stmt = $pdo->prepare('SELECT id FROM users WHERE username = :username LIMIT 1');
            $stmt->execute(['username'=>$username]);
            $uid = $stmt->fetchColumn();
            $key = $uid === false ? 'unknown' : 'account:'.(string)$uid;
            $dir = $storageRoot.'/auth';
            $lockPath = $dir.'/limiter.lock';
            if (is_link($lockPath) || (file_exists($lockPath) && !is_file($lockPath))) throw new RuntimeException('Invalid limiter lock');
            $lock = @fopen($lockPath,'c+');
            if (!$lock) throw new RuntimeException('Login limiter unavailable');
            try {
                if (!flock($lock,LOCK_EX)) throw new RuntimeException('Login limiter unavailable');
                $file = $dir.'/limiter.json';
                $now = time();
                $state = [];
                if (is_link($file) || (file_exists($file) && !is_file($file))) throw new RuntimeException('Invalid limiter file');
                if (file_exists($file)) {
                    $raw = file_get_contents($file,false,null,0,262145);
                    if ($raw === false || strlen($raw)>262144) throw new RuntimeException('Invalid limiter state');
                    $state = json_decode($raw,true,32,JSON_THROW_ON_ERROR);
                    if (!is_array($state)) throw new RuntimeException('Invalid limiter state');
                }
                foreach ($state as $k=>$times) {
                    if (!is_array($times)) throw new RuntimeException('Invalid limiter bucket');
                    $times = array_values(array_filter($times,static fn($t)=>is_int($t)&&$t>$now-900&&$t<=$now));
                    if ($times) $state[$k]=$times; else unset($state[$k]);
                }
                $attempts = $state[$key] ?? [];
                $global = $state['global'] ?? [];
                if (count($attempts)>=10 || count($global)>=100) {
                    http_response_code(429); $error='Příliš mnoho pokusů. Zkus to později.';
                } else {
                    $u = (new TramStatsCredentials($pdo))->verify($username,$password);
                    if ($u) unset($state[$key]);
                    else {
                        $state[$key][]=$now;
                        $state['global'][]=$now;
                        $error='Neplatné přihlašovací údaje.';
                    }
                    $encoded = json_encode($state,JSON_THROW_ON_ERROR);
                    $tmp = $dir.'/limiter-'.bin2hex(random_bytes(16)).'.tmp';
                    $out = fopen($tmp,'xb');
                    if (!$out) throw new RuntimeException('Login limiter write failed');
                    try {
                        try {
                            if (fwrite($out,$encoded)!==strlen($encoded) || !fflush($out) || !fsync($out)) throw new RuntimeException('Login limiter write failed');
                        } finally { fclose($out); }
                        if (!rename($tmp,$file)) throw new RuntimeException('Login limiter replace failed');
                    } finally { if (file_exists($tmp)) unlink($tmp); }
                    if ($u) {
                        $newSession = $sessions->begin($u,$password,time());
                        if (!session_regenerate_id(true)) throw new RuntimeException('Session rotation failed');
                        $_SESSION=$newSession;
                        header('Location: /',true,303); exit;
                    }
                }
            } finally { flock($lock,LOCK_UN); fclose($lock); }
        }
    }
} catch (Throwable $e) { http_response_code(503); echo 'Autentizace je nedostupná.'; exit; }
if (isset($_GET['api'])) {
    $paths = new StoragePaths($storageRoot, $publicRoot);
    $http = new AdminHttp(new AdminApi(new Storage($paths),new Catalog($paths)));
    $headers = ['origin'=>$_SERVER['HTTP_ORIGIN']??'', 'x-csrf-token'=>$_SERVER['HTTP_X_CSRF_TOKEN']??'', 'content-type'=>$_SERVER['CONTENT_TYPE']??''];
    $raw = '';
    if ($identity->role === Role::Admin && $_SERVER['REQUEST_METHOD']==='POST'
        && $headers['origin']===$origin
        && hash_equals($_SESSION['csrf'],$headers['x-csrf-token'])
        && strtolower(trim(explode(';',$headers['content-type'])[0]))==='application/json'
        && is_string($_GET['action']??null)) {
        if ((int)($_SERVER['CONTENT_LENGTH']??0)>48*1024*1024+65536) {
            http_response_code(413); header('Content-Type: application/json'); echo '{"error":"Request too large."}'; exit;
        }
        $raw = file_get_contents('php://input',false,null,0,48*1024*1024+65537);
        if ($raw===false) { http_response_code(400); exit; }
    }
    $r = $http->handle($identity,$_SERVER['REQUEST_METHOD'],$_GET,$headers,$raw ?: '', $origin,$_SESSION['csrf']);
    http_response_code($r['status']);
    foreach($r['headers'] as $k=>$v) header($k.': '.$v);
    echo json_encode($r['body'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE); exit;
}
$csrf = htmlspecialchars($_SESSION['csrf'],ENT_QUOTES,'UTF-8');
$navigation = static function (bool $mobile) use ($identity): string {
    $items = [['/', 'Vozáky', 'list'], ['https://tramstats.anlex.cz/', 'TramStats', 'tram']];
    if ($identity->role === Role::Admin) $items[] = ['/admin', 'Správa', 'settings'];
    $icons = ['list'=>'<path d="M4 6h16M4 12h16M4 18h16"/>','tram'=>'<rect x="5" y="3" width="14" height="15" rx="2"/><path d="M5 10h14M8 21l2-3m6 3-2-3"/>','settings'=>'<circle cx="12" cy="12" r="3"/><path d="M12 2v4m0 12v4M2 12h4m12 0h4M5 5l3 3m8 8 3 3M5 19l3-3m8-8 3-3"/>'];
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $html = '<nav class="site-nav '.($mobile?'site-mobile':'site-desktop').'" aria-label="'.($mobile?'Mobilní navigace':'Hlavní navigace').'">';
    foreach ($items as [$url,$label,$icon]) {
        $active = $url === '/admin' ? $path === '/admin' : ($url === '/' && $path !== '/admin');
        $html .= '<a href="'.$url.'"'.($active?' aria-current="page"':'').'><svg viewBox="0 0 24 24" aria-hidden="true">'.$icons[$icon].'</svg><span>'.$label.'</span></a>';
    }
    return $html.'</nav>';
};
$logout = '<form method="post" action="/"><input type="hidden" name="csrf" value="'.$csrf.'"><button name="action" value="logout">Odhlásit se</button></form>';
$accountMenu = '<details class="site-account"><summary>'.htmlspecialchars($identity->username ?? 'Účet', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').' ▾</summary><div class="site-account-items"><a href="https://tramstats.anlex.cz/">Účet v TramStats</a>'.$logout.'</div></details>';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$escape = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$renderDetail = static function(array $model, string $date, string $back, string $label, int $primaryLine) use ($escape,$identity): string {
    $renderer = new \Vozaky\TimetableRenderer();
    $scope = 'full';
    $scopeControl = '';
    if ($identity->role !== Role::Guest) {
        $personal = (new \Vozaky\PersonalTimetable())->build($model['display']);
        if ($personal !== null) {
            $scope = ($_GET['scope'] ?? null) === 'full' ? 'full' : 'personal';
            $scopeControl = $renderer->renderScope($scope);
            if ($scope === 'personal') {
                $model['display'] = $personal;
                $model['adaptive'] = (new \Vozaky\AdaptiveTimetable())->build($personal);
            }
        }
    }
    $actions = '';
    if ($identity->role === Role::Admin) {
        $query = http_build_query(['date'=>$date,'line'=>$primaryLine,'order'=>$model['order']]);
        $actions = '<div class="viewer-admin-actions"><a href="'.$escape('/admin?view=detail&'.$query).'">Spravovat vozák</a> <a href="'.$escape('/admin?view=graphics&'.$query).'">Grafický generátor</a></div>';
    }
    return '<div class="viewer-detail" data-scroll-key="'.$escape($date.'/'.implode('+',$model['lines']).'/'.$model['order'].($scope==='personal'?'/personal':'')).'"><div class="viewer-detail-heading"><a class="detail-back" href="'.$escape($back).'">← '.$escape($label).'</a><div class="detail-identity"><h1>'.$escape(implode('+',$model['lines'])).' / '.$escape((string)$model['order']).'</h1><time datetime="'.$escape($date).'">'.$escape(date('j. n. Y',strtotime($date))).'</time></div>'.$actions.'</div>'.$scopeControl.$renderer->render($model,true).'</div>';
};
if ($path !== '/admin' || $identity->role !== Role::Admin) {
    header('Content-Type: text/html; charset=utf-8');
    $account = $identity->role === Role::Guest ? '<a class="account-link" href="/?login=1">Přihlásit se</a>' : $accountMenu;
    $body = '';
    $dayRoute = is_string($path) && preg_match('/^\/[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$path) === 1;
    $detailRoute = is_string($path) && preg_match('~^/([0-9]{4}-[0-9]{2}-[0-9]{2})/([1-9][0-9]{0,9})-([1-9][0-9]{0,9})$~D',$path,$route) === 1;
    if ($path === '/admin' || ($path !== '/' && $path !== '/index.php' && !$dayRoute && !$detailRoute)) {
        http_response_code(404); $body = '<div class="system-state"><h1>Stránka nenalezena</h1><p>Požadovaná stránka není dostupná. Pokračuj přes katalog vozáků.</p><a href="/">Zpět na katalog</a></div>';
    } elseif ($identity->role === Role::Guest && !$dayRoute && !$detailRoute && (isset($_GET['login']) || $_SERVER['REQUEST_METHOD']==='POST')) {
        $body = '<section class="login-panel" aria-labelledby="login-title"><a class="login-back" href="/">← Zpět na Vozáky</a><h1 id="login-title">PŘIHLÁŠENÍ</h1><form class="login-form" method="post" action="/"><input type="hidden" name="csrf" value="'.$csrf.'"><label>Uživatelské jméno <input name="username" autocomplete="username" required maxlength="100"></label><label>Heslo <input type="password" name="password" autocomplete="current-password" required></label><button class="control-primary" name="action" value="login">Přihlásit</button><p class="feedback feedback-error" role="alert">'.$escape($error).'</p></form></section>';
        echo '<!doctype html><html lang="cs"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Vozáky – Přihlášení</title><link rel="stylesheet" href="/admin.css"></head><body class="login-page"><main>'.$body.'</main></body></html>'; exit;
    } else {
        try {
            $paths = new StoragePaths($storageRoot,$publicRoot);
            $service = new \Vozaky\AuthorizedCirculations(new Storage($paths),new Catalog($paths),$identity->role);
            if ($detailRoute) {
                [$unused,$date,$line,$order] = $route;
                if ((int)$line > 2147483647 || (int)$order > 2147483647) throw new InvalidArgumentException('Invalid identity');
                $model = $service->timetable($date,(int)$line,(int)$order);
                if ($model === null) { http_response_code(404); $body = '<div class="system-state"><h1>Stránka nenalezena</h1><p>Požadovaná stránka není dostupná. Pokračuj přes katalog vozáků.</p><a href="/">Zpět na katalog</a></div>'; }
                else {
                    $dayEntries = $service->catalog($date)['entries'];
                    $multiple = count($dayEntries) > 1;
                    $body = $renderDetail($model,$date,$multiple ? '/'.$date : '/',$multiple ? 'Zpět na den' : 'Zpět na katalog',(int)$line);
                }
            } elseif ($dayRoute) {
                $date = substr($path,1);
                $entries = $service->catalog($date)['entries'];
                if (count($entries) === 1) {
                    $entry = $entries[0];
                    $model = $service->timetable($date,$entry['line'],$entry['order']);
                    if ($model === null) { http_response_code(404); $body = '<div class="system-state"><h1>Stránka nenalezena</h1><p>Požadovaná stránka není dostupná. Pokračuj přes katalog vozáků.</p><a href="/">Zpět na katalog</a></div>'; }
                    else $body = $renderDetail($model,$date,'/','Zpět na katalog',(int)$entry['line']);
                } elseif (!$entries) { http_response_code(404); $body = '<div class="system-state"><h1>Stránka nenalezena</h1><p>Požadovaná stránka není dostupná. Pokračuj přes katalog vozáků.</p><a href="/">Zpět na katalog</a></div>'; }
                else $body = (new \Vozaky\CatalogRenderer())->render($service,['date'=>$date],true);
            } else $body = (new \Vozaky\CatalogRenderer())->render($service,$_GET);
            if ($dayRoute && $entries && http_response_code() < 400 && $identity->role===Role::Admin) {
                try {
                    $body.=(new \Vozaky\TimetableRenderer())->renderDayMileage($service->dayMileage($date));
                } catch (Throwable $e) {
                    $body='<p class="feedback feedback-error" role="alert">Denní souhrn není dostupný; katalog může být neúplný nebo se právě mění.</p>'.$body;
                }
            }
        } catch (InvalidArgumentException $e) {
            http_response_code(($dayRoute||$detailRoute)?404:400); $body = ($dayRoute||$detailRoute)?'<div class="system-state"><h1>Stránka nenalezena</h1><p>Požadovaná stránka není dostupná. Pokračuj přes katalog vozáků.</p><a href="/">Zpět na katalog</a></div>':'<div class="system-state"><h1>Neplatný filtr</h1><p>Uprav výběr v katalogu nebo zruš všechny filtry.</p><a href="/">Zrušit filtry</a></div>';
        } catch (Throwable $e) {
            http_response_code(503); $body = '<div class="system-state"><h1>Katalog je nedostupný</h1><p>Načtení se nezdařilo. Zkus katalog otevřít později.</p><a href="/">Zkusit znovu</a></div>';
        }
    }
    echo '<!doctype html><html lang="cs"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Vozáky</title><link rel="stylesheet" href="/admin.css"><link rel="stylesheet" href="/?asset=timetable.css"></head><body><header class="top"><a class="site-brand" href="/" aria-label="Vozáky – katalog"><strong>VOZÁKY</strong></a>'.$navigation(false).$account.'</header><main>'.$body.'</main>'.$navigation(true).'<script defer src="/?asset=timetable-scroll.js"></script></body></html>'; exit;
}
$html = file_get_contents($admin.'/index.html');
// Only the site header receives global navigation; internal detail headers do not.
$headerEnd = strpos($html,'</header>');
if ($headerEnd === false) throw new RuntimeException('Missing site header');
$html = substr_replace($html,$navigation(false).$accountMenu,$headerEnd,0);
$html = str_replace('</head>','<meta name="csrf" content="'.htmlspecialchars($_SESSION['csrf'],ENT_QUOTES).'"></head>',$html);
$html = str_replace('</body>',$navigation(true).'<script type="module" src="/local-bootstrap.mjs"></script></body>',$html);
header('Content-Type: text/html; charset=utf-8');
echo $html;
