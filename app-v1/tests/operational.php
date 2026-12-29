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
// VZ-05B: technical depot movements belong to the operational sections.
$d=json_decode($raw);
$d->trips[0]->stops[0]->events=['departure_start'];
$d->trips[0]->stops[1]->events=['departure_end','chain'];
$d->trips[1]->stops[0]->events=['return_start'];
$last=$d->trips[1]->stops[1];
unset($last->events);
$last->name='Vozovna Kobylisy';
$d->trips[1]->stops[]=(object)['name'=>'Depo KO','time'=>$last->time,'km'=>0.655,'events'=>['return_end']];
check($v->validate(json_encode($d,JSON_THROW_ON_ERROR))['valid'],'return includes depot movement');
$last->events=['return_end'];
unset($d->trips[1]->stops[2]->events);
$r=$v->validate(json_encode($d,JSON_THROW_ON_ERROR));
check(!$r['valid'] && in_array('return_not_final',array_column($r['errors'],'code'),true),'premature return end before depot');
check(!$v->validate('{}')['valid'],'structural gate');
echo "$count operational checks passed\n";
