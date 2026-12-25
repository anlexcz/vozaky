<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use Vozaky\{StoragePaths,Storage,ImportPreview};
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function cleanup(string $p):void{if(is_link($p)||is_file($p)){unlink($p);return;}if(is_dir($p)){foreach(scandir($p) as $n)if($n!=='.'&&$n!=='..')cleanup($p.DIRECTORY_SEPARATOR.$n);rmdir($p);}}
$b=sys_get_temp_dir().'/vozaky-preview-'.bin2hex(random_bytes(8));mkdir($b);mkdir("$b/public");mkdir("$b/storage");
try{
$s=new Storage(new StoragePaths("$b/storage","$b/public"));$p=new ImportPreview($s);
$r=$p->inspect('{}');check(!$r['valid']&&$r['preview']===null,'invalid');
$raw=file_get_contents(__DIR__.'/fixtures/06-neuplny.json');$d=json_decode($raw,true);
$r=$p->inspect($raw);check($r['valid']&&$r['warning_count']>0,'warnings');
check($r['preview']['trips']===count($d['trips']),'trips');
check($r['preview']['stops']===array_sum(array_map(fn($t)=>count($t['stops']),$d['trips'])),'stops');
check(!$r['preview']['exists']&&!$r['preview']['public_on_import'],'new private');
check($r['preview']['input_hash']===hash('sha256',$raw),'hash');
check($s->read($d['date'],$d['trips'][0]['line'],$d['order'])===null,'no write');
$s->save($raw);check($p->inspect($raw)['preview']['exists'],'existing');
echo "8 import preview checks passed\n";
}finally{cleanup($b);}
