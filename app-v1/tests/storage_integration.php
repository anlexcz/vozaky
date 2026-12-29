<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use Vozaky\StoragePaths;
use Vozaky\Storage;
use Vozaky\Catalog;
$count=0;
function check(bool $ok,string $label):void{global $count;if(!$ok)throw new RuntimeException($label);$count++;}
function cleanup(string $p):void{if(is_link($p)||is_file($p)){unlink($p);return;}if(is_dir($p)){foreach(scandir($p) as $n)if($n!=='.'&&$n!=='..')cleanup($p.DIRECTORY_SEPARATOR.$n);rmdir($p);}}
function rejects(callable $fn):bool{try{$fn();return false;}catch(RuntimeException $e){return true;}}
$b=sys_get_temp_dir().'/vozaky-int-'.bin2hex(random_bytes(8));mkdir($b);mkdir("$b/public");mkdir("$b/storage");
try{
$p=new StoragePaths("$b/storage","$b/public");$s=new Storage($p);$other=new Storage($p);$c=new Catalog($p);
$d=json_decode(file_get_contents(__DIR__.'/fixtures/04-retezeni-pulnoc.json'));
$d->date='2026-12-31';$d->order=58;$d->public=true;
$raw=json_encode($d);$r=$s->save($raw);$h=$r['hash'];
check($r['status']==='created','create');
check(count($c->scan(null,6)['entries'])===1,'catalog chained');
check(!$c->scan()['entries'][0]['public'],'private import');
$d->note='first update';$r=$other->save(json_encode($d),true,$h);
check($r['status']==='updated','second client update');
$d->note='stale update';
check($s->save(json_encode($d),true,$h)['status']==='stale','stale client');
check(json_decode($s->read($d->date,5,58)['json'])->note==='first update','preserved newer data');
$h=$r['hash'];$d->trips[0]->stops[0]->km=-1;
check($s->save(json_encode($d),true,$h)['status']==='invalid','invalid update');
check($s->read($d->date,5,58)['hash']===$h,'invalid preserves bytes');
$d->trips[0]->stops[0]->km=0;
$r=$s->setPublic($d->date,5,58,true,$h);
check($c->scan()['entries'][0]['public'],'catalog publication');
check($other->delete($d->date,5,58,$h)['status']==='stale','stale delete');
$path=$p->path($d->date,5,58);
file_put_contents($path,'{}');
check($c->scan()['entries']===[] && count($c->scan()['issues'])===1,'corrupt catalog');
check(rejects(fn()=>$s->read($d->date,5,58)),'corrupt read');
check($s->save(json_encode($d))['status']==='conflict','corrupt import conflict');
check($s->save(json_encode($d),true,$h)['status']==='stale','corrupt stale update');
check($s->delete($d->date,5,58,$h)['status']==='stale','corrupt stale delete');
check(file_get_contents($path)==='{}','corrupt bytes preserved');
$badHash=hash('sha256','{}');
check($s->inspectStored($d->date,5,58)['hash']===$badHash,'recovery hash');
$fixed=$s->save(json_encode($d),true,$badHash);
check($fixed['status']==='updated','corrupt recovery');
check(!$c->scan()['entries'][0]['public'],'recovery private');
file_put_contents($path,'{}');
check($s->delete($d->date,5,58,$badHash)['status']==='deleted','corrupt delete');
$r=$s->save(json_encode($d));
check($r['status']==='created','reimport');
check($s->delete($d->date,5,58,$r['hash'])['status']==='deleted','delete');
check($c->scan()['dates']===[],'catalog after deletion');
check(glob(dirname($path).'/.tmp-*')===[],'no temporary leftovers');
echo "$count storage integration checks passed\n";
}finally{cleanup($b);}
