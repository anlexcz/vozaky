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
$saved=$s->save($raw);check($saved['status']==='created','synthetic created');check($p->inspect($raw)['preview']['exists'],'existing');
check($s->delete($d['date'],$d['trips'][0]['line'],$d['order'],$saved['hash'])['status']==='deleted','synthetic cleanup before real fixtures');
echo "8 import preview checks passed\n";

// VZ-05H.5: synthetic untimed technical return through the complete import path.
$x=json_decode(file_get_contents(__DIR__.'/fixtures/02-vyjezd-zatah.json'),true);
$x['trips'][0]['stops'][0]['depot']=.220;
$x['trips'][0]['stops'][3]['loop']=.306;
$x['trips'][0]['stops'][3]['depot']=.655;
unset($x['trips'][0]['stops'][3]['time']);
$x['order']=999;
$raw=json_encode($x);
check($p->inspect($raw)['valid'],'untimed technical import');
$s->save($raw);
$a=new \Vozaky\AuthorizedCirculations($s,new \Vozaky\Catalog(new StoragePaths("$b/storage","$b/public")),\Vozaky\Role::Admin);
$m=$a->timetable($x['date'],6,999);
check(abs($m['mileage']['personal']['known_km']-5.181)<1e-9,'technical personal total');
check(str_contains((new \Vozaky\TimetableRenderer())->render($m),'Smyčka:'),'loop rendered');
check(str_contains((new \Vozaky\TimetableRenderer())->render($m),'Depo:'),'depot rendered');
// VZ-05G: optional real files remain outside the repository and production storage.
$dir=getenv('VOZAKY_REAL_FIXTURES');
if($dir!==false && $dir!==''){
    $names=['261224-10-55.json','261225-25-2.json','261229-1-3.json','261231-6-58.json','270102-17-21.json'];
    $admin=new \Vozaky\AuthorizedCirculations($s,new \Vozaky\Catalog(new StoragePaths("$b/storage","$b/public")),\Vozaky\Role::Admin);
    $user=new \Vozaky\AuthorizedCirculations($s,new \Vozaky\Catalog(new StoragePaths("$b/storage","$b/public")),\Vozaky\Role::User);
    $guest=new \Vozaky\AuthorizedCirculations($s,new \Vozaky\Catalog(new StoragePaths("$b/storage","$b/public")),\Vozaky\Role::Guest);
    foreach($names as $name){
        $raw=file_get_contents($dir.DIRECTORY_SEPARATOR.$name);
        check($raw!==false,$name.' readable');
        $r=$p->inspect($raw);
        check($r['valid'],$name.' validation: '.json_encode($r['errors']??[],JSON_UNESCAPED_UNICODE));
        $d=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        $date=$d['date'];$line=$d['trips'][0]['line'];$order=$d['order'];
        $saved=$admin->save($raw);
        check($saved['status']==='created',$name.' save: '.$saved['status']);
        check($guest->detail($date,$line,$order)===null,$name.' private');
        $m=$admin->timetable($date,$line,$order);
        $u=$user->timetable($date,$line,$order);
        check($m!==null&&$u!==null,$name.' timetable');
        check(isset($m['mileage'])&&!isset($u['mileage']),$name.' mileage permission');
        $sum=0.0;$personal=0.0;$active=false;$bp=false;$unknown=0;
        foreach($d['trips'] as $ti=>$t)foreach($t['stops'] as $si=>$st){
            $before=$active&&!$bp;
            if($st['km']===null)$unknown++;else{$sum+=$st['km'];if($active&&!$bp)$personal+=$st['km'];}
            $e=$st['events']??[];
            if(in_array('duty_end',$e,true))$active=false;
            if(in_array('break_start',$e,true))$bp=true;
            if(in_array('break_end',$e,true))$bp=false;
            if(in_array('duty_start',$e,true))$active=true;
            $final=$ti===count($d['trips'])-1 && $si===count($t['stops'])-1 && in_array('return_end',$e,true);
            foreach(['loop','depot'] as $field)if(array_key_exists($field,$st)){
                if($st[$field]===null)$unknown++;else{$sum+=$st[$field];if($final?$before:($active&&!$bp))$personal+=$st[$field];}
            }
        }
        check(abs($m['mileage']['total']['known_km']-$sum)<1e-8,$name.' total');
        check(abs($m['mileage']['personal']['known_km']-$personal)<1e-8,$name.' personal');
        check($m['mileage']['total']['unknown_segments']===$unknown,$name.' unknown');
        foreach($user->detail($date,$line,$order)['trips'] as $trip)foreach($trip['stops'] as $stop)
            check(!array_intersect(['km','loop','depot'],array_keys($stop)),$name.' distance privacy');
        $renderer=new \Vozaky\TimetableRenderer();
        check(str_contains($renderer->render($m),'class="mileage-summary"'),$name.' admin render');
        check(!str_contains($renderer->render($u),'class="mileage-summary"'),$name.' user render');
        check($p->inspect($raw)['preview']['exists'],$name.' stored');
        echo "$name PASS\n";
    }
}
}finally{cleanup($b);}
