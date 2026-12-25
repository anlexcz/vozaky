<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use Vozaky\StoragePaths;
use Vozaky\Storage;
$count=0;
function check(bool $ok,string $label):void{global $count;if(!$ok)throw new RuntimeException($label);$count++;}
function cleanup(string $p):void{if(is_link($p)||is_file($p)){unlink($p);return;}if(is_dir($p)){foreach(scandir($p) as $n)if($n!=='.'&&$n!=='..')cleanup($p.DIRECTORY_SEPARATOR.$n);rmdir($p);}}
$b=sys_get_temp_dir().'/vozaky-store-'.bin2hex(random_bytes(8));mkdir($b);mkdir("$b/public");mkdir("$b/storage");
try{
$p=new StoragePaths("$b/storage","$b/public");$s=new Storage($p);
$d=json_decode(file_get_contents(__DIR__.'/fixtures/04-retezeni-pulnoc.json'));
$d->date='2026-12-31';$d->order=58;$d->public=true;
$raw=json_encode($d);
check($s->save('{')['status']==='invalid','invalid');
$r=$s->save($raw);check($r['status']==='created','create');
if(PHP_OS_FAMILY!=='Windows') check((fileperms($p->path($d->date,5,58))&0777)===0600,'private file permissions');
$h=$r['hash'];$old=$s->read($d->date,5,58);
check(json_decode($old['json'])->public===false,'private default');
check($s->save($raw)['status']==='duplicate','duplicate');
$d->note='Changed';$raw=json_encode($d);
check($s->save($raw)['status']==='conflict','conflict');
check($s->save($raw,true,'wrong')['status']==='stale','stale update');
check($s->read($d->date,5,58)===$old,'original preserved');
$r=$s->setPublic($d->date,5,58,true,$h);check($r['status']==='updated','publish');
$d->public=false;$r=$s->save(json_encode($d),true,$r['hash']);
check($r['status']==='updated','explicit update');
check(json_decode($s->read($d->date,5,58)['json'])->public===true,'visibility preserved');
check($s->delete($d->date,5,58,$h)['status']==='stale','stale delete');
check($s->delete($d->date,5,58,$r['hash'])['status']==='deleted','delete');
check($s->read($d->date,5,58)===null,'missing read');
check($s->save($raw,true,$h)['status']==='missing','update missing');
check(glob(dirname($p->path($d->date,5,58)).'/.tmp-*')===[],'no temporary leftovers');
echo "$count storage checks passed\n";
}finally{cleanup($b);}
