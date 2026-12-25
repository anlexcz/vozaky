<?php
declare(strict_types=1);
$entry = dirname(__DIR__).'/public/index.php';
$cases = [
    ['wrong host', ['HTTP_HOST'=>'evil.example','HTTPS'=>'on'], 400],
    ['missing host', ['HTTPS'=>'on'], 400],
    ['plain HTTP', ['HTTP_HOST'=>'vozaky.anlex.cz'], 403],
    ['forged proxy', ['HTTP_HOST'=>'vozaky.anlex.cz','HTTP_X_FORWARDED_PROTO'=>'https'], 403],
    ['HTTPS off', ['HTTP_HOST'=>'vozaky.anlex.cz','HTTPS'=>'off'], 403],
    ['missing config', ['HTTP_HOST'=>'vozaky.anlex.cz','HTTPS'=>'on'], 503],
    ['public config', ['HTTP_HOST'=>'vozaky.anlex.cz','HTTPS'=>'on'], 503, $entry],
];
foreach ($cases as $case) {
    [$name,$server,$expected] = $case;
    $code = '$_SERVER='.var_export($server,true).'; putenv('.var_export('VOZAKY_PRODUCTION_CONFIG='.($case[3]??''),true).'); register_shutdown_function(static function(){echo "\\nSTATUS=".http_response_code();}); require '.var_export($entry,true).';';
    $proc = proc_open([PHP_BINARY,'-r',$code],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if (!is_resource($proc)) throw new RuntimeException('Cannot start PHP');
    $out=stream_get_contents($pipes[1]); fclose($pipes[1]);
    $err=stream_get_contents($pipes[2]); fclose($pipes[2]);
    $exit=proc_close($proc);
    if ($exit!==0 || $err!=='' || !str_ends_with($out,"\nSTATUS=".$expected)) throw new RuntimeException($name.': '.$out.' '.$err);
    echo $name." PASS\n";
}
