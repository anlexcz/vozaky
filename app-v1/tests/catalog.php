<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use Vozaky\StoragePaths;
use Vozaky\Catalog;
$count=0;
function check(bool $ok,string $label):void{global $count;if(!$ok)throw new RuntimeException($label);$count++;}
function cleanup(string $p):void{if(is_link($p)||is_file($p)){unlink($p);return;}if(is_dir($p)){foreach(scandir($p) as $n)if($n!=='.'&&$n!=='..')cleanup($p.DIRECTORY_SEPARATOR.$n);rmdir($p);}}
$b=sys_get_temp_dir().'/vozaky-cat-'.bin2hex(random_bytes(8));mkdir($b);mkdir("$b/public");mkdir("$b/storage");
try{
$p=new StoragePaths("$b/storage","$b/public");$c=new Catalog($p);
check($c->scan()['entries']===[],'empty');
$d=json_decode(file_get_contents(__DIR__.'/fixtures/04-retezeni-pulnoc.json'));
$d->date='2026-12-31';$d->order=58;$d->public=false;
file_put_contents($p->path($d->date,5,58,true),json_encode($d));
$d->date='2027-01-01';$d->order=59;$d->public=true;
file_put_contents($p->path($d->date,5,59,true),json_encode($d));
file_put_contents($p->path($d->date,5,60,true),json_encode($d));
file_put_contents($p->path($d->date,5,61,true),'{');
$r=$c->scan();
check(count($r['entries'])===2,'valid entries');
check(count($r['issues'])===2,'invalid and mismatched');
check($r['dates']===['2027-01-01','2026-12-31'],'date order');
check($r['entries'][0]['public']===true && $r['entries'][1]['public']===false,'visibility metadata');
check(count($c->scan('2026-12-31')['entries'])===1,'date filter');
check(count($c->scan(null,6)['entries'])===2,'chained line filter');
check(count($c->scan(null,93)['entries'])===0,'absent line');
check(count($c->scan(null,null,59)['entries'])===1,'order filter');
check(count($c->scan('2026-12-31',6,59)['entries'])===0,'combined filter');
check(!isset($r['entries'][0]['trips']),'metadata only');
$oversize=$p->path('2027-01-01',5,62,true);
$fh=fopen($oversize,'wb');ftruncate($fh,\Vozaky\Storage::MAX_BYTES+1);fclose($fh);
$r=$c->scan();
check(count($r['entries'])===2 && count($r['issues'])===3,'oversized catalog file isolated');
try{(new \Vozaky\Storage($p))->read('2027-01-01',5,62);throw new LogicException('oversized read accepted');}
catch(RuntimeException $e){check(str_contains($e->getMessage(),'limit'),'oversized storage read rejected');}
echo "$count catalog checks passed\n";
}finally{cleanup($b);}
