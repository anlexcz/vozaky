<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$v = new Vozaky\OperationalValidator();
$count=0;
function check(bool $ok,string $label): void {
    global $count;
    if (!$ok) { throw new RuntimeException($label); }
    $count++;
}
foreach(glob(__DIR__.'/fixtures/*.json') as $f) {
    check($v->validate(file_get_contents($f))['valid'],basename($f));
}
$raw=file_get_contents(__DIR__.'/fixtures/04-retezeni-pulnoc.json');
$cases=[
    ['operation_unmatched_end',fn($d)=>$d->trips[0]->stops[0]->events=['departure_end']],
    ['operation_unclosed',fn($d)=>$d->trips[0]->stops[0]->events=['departure_start']],
    ['operation_overlap',fn($d)=>$d->trips[0]->stops[0]->events=['departure_start','return_start']],
    ['chain_boundary',fn($d)=>$d->trips[0]->stops[0]->events=['chain']],
    ['chain_boundary',fn($d)=>$d->trips[1]->stops[1]->events=['chain']],
    ['chain_boundary',function($d){$d->trips[1]->line=5;$d->lines=[5];}],
    ['chain_transfer',function($d){$d->trips[0]->stops[1]->events=['chain','transfer_start'];$d->trips[1]->stops[0]->events=['transfer_end'];}],
    ['return_not_final',function($d){$d->trips[0]->stops[0]->events=['return_start'];$d->trips[0]->stops[1]->events=['return_end'];}],
];
foreach($cases as [$code,$mutate]){
    $d=json_decode($raw);$mutate($d);
    $r=$v->validate(json_encode($d,JSON_THROW_ON_ERROR));
    check(!$r['valid'] && in_array($code,array_column($r['errors'],'code'),true),$code);
}
$d=json_decode($raw);
$d->trips[0]->stops[0]->events=['departure_start'];
$d->trips[0]->stops[1]->events=['departure_end','chain'];
$d->trips[1]->stops[0]->events=['return_start'];
$d->trips[1]->stops[1]->events=['return_end'];
check($v->validate(json_encode($d))['valid'],'separate operational sections');
$d=json_decode($raw);
$d->trips[0]->stops[0]->events=['departure_start'];
$d->trips[0]->stops[1]->events=['return_start','departure_end'];
$d->trips[1]->stops[1]->events=['return_end'];
check($v->validate(json_encode($d))['valid'],'close before open regardless of array order');
// VZ-05H.2: technical distances are outside stops.
$d=json_decode(file_get_contents(__DIR__.'/fixtures/02-vyjezd-zatah.json'));
$d->trips[0]->stops[0]->depot=0.220;
$d->trips[0]->stops[3]->depot=0.655;
$d->trips[0]->stops[3]->name='Vozovna Kobylisy';
check($v->validate(json_encode($d))['valid'],'technical distances with boundaries');
$d->trips[0]->stops[3]->depot=null;
check($v->validate(json_encode($d))['valid'],'unknown technical distance');
$d->trips[0]->stops[3]->depot=0;
check($v->validate(json_encode($d))['valid'],'zero technical distance');
foreach(['Depo KO','Vrata KO'] as $name){
    $x=clone $d;
    $x=json_decode(json_encode($x));
    $x->trips[0]->stops[3]->name=$name;
    $r=$v->validate(json_encode($x));
    check(!$r['valid'] && in_array('internal_stop',array_column($r['errors'],'code'),true),'internal point rejected');
}
foreach([0,1] as $index){
    $x=json_decode($raw);
    $x->trips[0]->stops[$index]->depot=null;
    $r=$v->validate(json_encode($x));
    check(!$r['valid'] && in_array('technical_boundary',array_column($r['errors'],'code'),true),'missing boundary '.$index);
}
$d=json_decode(file_get_contents(__DIR__.'/fixtures/02-vyjezd-zatah.json'));
unset($d->trips[0]->stops[3]->time);
check($v->validate(json_encode($d))['valid'],'untimed return');
$d=json_decode($raw);
unset($d->trips[0]->stops[0]->time);
check(!$v->validate(json_encode($d))['valid'],'regular time required');
check(!$v->validate('{}')['valid'],'structural gate');
echo "$count operational checks passed\n";
