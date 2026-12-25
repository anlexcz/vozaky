<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$v=new Vozaky\Validator();
$count=0;
function check(bool $ok,string $label): void {
    global $count;
    if (!$ok) throw new RuntimeException($label);
    $count++;
}
function stop(string $name,string $time,?float $km,array $events=[],?string $arrival=null): array {
    $s=compact('name','time','km');
    if($events) $s['events']=$events;
    if($arrival!==null) $s['arrival']=$arrival;
    return $s;
}
function encode(array $d): string {return json_encode($d,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
$base=['version'=>'1.0','date'=>'2028-02-29','lines'=>[93,6],'order'=>58,'public'=>false,'trips'=>[
    ['id'=>1,'line'=>6,'stops'=>[
        stop('Vozovna','23:00',0,['departure_start','duty_start']),
        stop('A','23:10',1,['departure_end']),
        stop('A','23:59',0.4,['chain','break_start'],'23:58'),
    ]],
    ['id'=>2,'line'=>93,'stops'=>[
        stop('A','24:01',0.1,['break_end']),
        stop('B','24:30',null,['duty_end']),
        stop('C','25:00',2,['duty_start','transfer_start']),
        stop('D','25:10',1,['transfer_end','return_start']),
        stop('Vozovna','25:20',1,['return_end','duty_end']),
    ]],
]];
$raw=encode($base);
$r=$v->validate($raw);
check($r['valid'] && $r['status']==='warning','combined circulation');
check($r['identity']['filename']==='280229-6-58.json','identity first actual line');
check($r['warning_count']===1 && $r['warnings'][0]['path']==='/trips/1/stops/1/km','unknown distance location');
check($r===$v->validate($raw),'deterministic result');
$d=$base;$d['trips'][1]['stops'][1]['km']=0;
check($v->validate(encode($d))['status']==='valid','known zero');
$d=$base;$d['trips'][1]['stops'][1]['km']=0.000001;
check($v->validate(encode($d))['status']==='valid','small positive distance');
$d=$base;$d['trips'][1]['stops'][0]['time']='23:59';
check($v->validate(encode($d))['valid'],'equal boundary time');
$d=$base;$d['trips'][1]['stops'][0]['time']='00:01';
check(!$v->validate(encode($d))['valid'],'midnight regression');
$d=$base;$d['date']='2027-02-29';
check(!$v->validate(encode($d))['valid'],'invalid leap day');
$d=$base;$d['trips'][1]['stops'][7]=stop('X','99:59',0);
$d['trips'][1]['stops']=array_values($d['trips'][1]['stops']);
check(!$v->validate(encode($d))['valid'],'return not final');
$d=$base;$d['trips'][1]['stops'][4]['time']='99:59';
check($v->validate(encode($d))['valid'],'maximum extended time');
$d=$base;$d['trips'][1]['stops'][4]['time']='100:00';
check(!$v->validate(encode($d))['valid'],'time beyond contract');
$d=$base;$d['trips'][1]['stops'][2]['events']=['transfer_start'];
check(!$v->validate(encode($d))['valid'],'missing second duty start');
$d=$base;$d['trips'][1]['stops'][0]['events']=['break_end','transfer_start'];
check(!$v->validate(encode($d))['valid'],'chain and transfer conflict');
$d=$base;unset($d['public']);
check(!$v->validate(encode($d))['valid'],'required public not defaulted');
$d=$base;$d['trips'][1]['stops'][1]['km']=-0.001;
check(!$v->validate(encode($d))['valid'],'negative distance');
foreach(glob(__DIR__.'/fixtures/*.json') as $f){
    $r=$v->validate(file_get_contents($f));
    check($r['valid'] && $r['error_count']===0,basename($f));
}
foreach(['','null','true','[]','{}','{"version":'] as $bad){
    $r=$v->validate($bad);
    check(!$r['valid'] && $r['identity']===null && $r['error_count']>0,'malformed input');
}
echo "$count integration checks passed\n";
