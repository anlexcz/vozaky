<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use Vozaky\StoragePaths;
$count=0;
function check(bool $ok,string $label): void {global $count;if(!$ok)throw new RuntimeException($label);$count++;}
function rejects(callable $fn): bool {try{$fn();return false;}catch(InvalidArgumentException|RuntimeException $e){return true;}}
function cleanup(string $p): void {if(is_link($p)||is_file($p)){unlink($p);return;}if(is_dir($p)){foreach(scandir($p) as $n)if($n!=='.'&&$n!=='..')cleanup($p.DIRECTORY_SEPARATOR.$n);rmdir($p);}}
$base=sys_get_temp_dir().DIRECTORY_SEPARATOR.'vozaky-'.bin2hex(random_bytes(8));
mkdir($base,0700);mkdir("$base/public");mkdir("$base/storage");
try {
    $s=new StoragePaths("$base/storage","$base/public");
    $p=$s->path('2026-12-31',6,58);
    check(str_replace('\\','/',$p)===str_replace('\\','/',realpath("$base/storage")).'/vozaky/2026/12/2026-12-31/6-58.json','canonical path');
    check(!is_dir(dirname($p)),'read does not create');
    check($s->path('2026-12-31',6,58,true)===$p && is_dir(dirname($p)),'create directories');
    check(!file_exists($p),'no implicit file creation');
    check(rejects(fn()=>$s->path('../2026-12-31',6,58)),'traversal');
    check(rejects(fn()=>$s->path('2026-02-29',6,58)),'invalid date');
    check(rejects(fn()=>$s->path('2026-12-31',0,58)),'invalid line');
    check(rejects(fn()=>$s->path('2026-12-31',6,-1)),'invalid order');
    check(rejects(fn()=>new StoragePaths("$base/public","$base/public")),'public root');
    check(rejects(fn()=>new StoragePaths($base,"$base/public")),'ancestor root');
    if(PHP_INT_SIZE>=8) check(rejects(fn()=>$s->path('2026-12-31',2147483648,58)),'oversized identity');
    mkdir("$base/public/private");
    check(rejects(fn()=>new StoragePaths("$base/public/private","$base/public")),'public descendant');
    check(rejects(fn()=>new StoragePaths("$base/missing","$base/public")),'missing root');
    if(PHP_OS_FAMILY!=='Windows'){
        symlink("$base/public", "$base/storage/vozaky/2027");
        check(rejects(fn()=>$s->path('2027-01-01',6,58,true)),'directory symlink');
        symlink("$base/public/file.json",$p);
        check(rejects(fn()=>$s->path('2026-12-31',6,58)),'file symlink');
    }
    echo "$count storage path checks passed\n";
} finally {cleanup($base);}
