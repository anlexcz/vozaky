<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$v = new Vozaky\DutyValidator();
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
$base=json_decode($raw);
foreach($base->trips as $trip) foreach($trip->stops as $stop) {
    if(isset($stop->events)) {
        $stop->events=array_values(array_diff($stop->events,['duty_start','duty_end','break_start','break_end']));
        if(!$stop->events) unset($stop->events);
    }
}
$raw=json_encode($base);
$cases=[
    ['first_km',fn($d)=>$d->trips[0]->stops[0]->km=1],
    ['first_km',fn($d)=>$d->trips[0]->stops[0]->km=null],
    ['invalid_duty_end',fn($d)=>$d->trips[0]->stops[0]->events=['duty_end']],
    ['invalid_break_start',fn($d)=>$d->trips[0]->stops[0]->events=['break_start']],
    ['invalid_break_end',fn($d)=>$d->trips[0]->stops[0]->events=['break_end']],
    ['unclosed_duty',fn($d)=>$d->trips[0]->stops[0]->events=['duty_start']],
    ['invalid_duty_start',function($d){$d->trips[0]->stops[0]->events=['duty_start'];$d->trips[1]->stops[0]->events=['duty_start'];}],
    ['unclosed_break',function($d){$d->trips[0]->stops[0]->events=['duty_start'];$d->trips[1]->stops[0]->events=['break_start'];}],
    ['invalid_duty_end',function($d){$d->trips[0]->stops[0]->events=['duty_start'];$d->trips[1]->stops[0]->events=['break_start'];$d->trips[1]->stops[1]->events=['duty_end'];}],
];
foreach($cases as [$code,$mutate]){
    $d=json_decode($raw);$mutate($d);
    $r=$v->validate(json_encode($d,JSON_THROW_ON_ERROR));
    check(!$r['valid'] && in_array($code,array_column($r['errors'],'code'),true),$code);
}
$d=json_decode($raw);$d->trips[1]->stops[0]->km=null;
$r=$v->validate(json_encode($d));
check($r['valid'] && count($r['warnings'])===1 && $r['warnings'][0]['code']==='unknown_km','unknown km warning');
$d=json_decode($raw);$d->trips[0]->stops[0]->events=['duty_start'];$d->trips[0]->stops[1]->events=['chain','break_end','break_start'];$d->trips[1]->stops[1]->events=['duty_end'];
check($v->validate(json_encode($d))['valid'],'BP during dwell');
$d=json_decode($raw);$d->trips[0]->stops[0]->events=['duty_start'];$d->trips[0]->stops[1]->events=['chain','duty_start','duty_end'];$d->trips[1]->stops[1]->events=['duty_end'];
check($v->validate(json_encode($d))['valid'],'close and reopen duty');
check(!$v->validate('{}')['valid'],'structural gate');
echo "$count duty checks passed\n";
