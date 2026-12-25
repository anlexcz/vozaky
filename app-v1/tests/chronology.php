<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$v = new Vozaky\CirculationValidator();
$count = 0;
function check(bool $ok, string $label): void {
    global $count;
    if (!$ok) { throw new RuntimeException($label); }
    $count++;
}
foreach (glob(__DIR__.'/fixtures/*.json') as $f) {
    $r=$v->validate(file_get_contents($f));
    check($r['valid'] && $r['identity'] !== null, basename($f));
}
$raw=file_get_contents(__DIR__.'/fixtures/04-retezeni-pulnoc.json');
$r=$v->validate($raw);
check($r['identity']['filename']==='261231-5-58.json', 'filename');
$cases=[
    ['duplicate_trip_id',fn($d)=>$d->trips[1]->id=$d->trips[0]->id],
    ['lines_mismatch',fn($d)=>$d->lines=[5]],
    ['lines_mismatch',fn($d)=>$d->lines=[5,6,93]],
    ['chronology',fn($d)=>$d->trips[1]->stops[0]->time='00:05'],
    ['chronology',fn($d)=>$d->trips[0]->stops[1]->time='23:40'],
    ['arrival_after_departure',fn($d)=>$d->trips[0]->stops[0]->arrival='23:51'],
    ['chronology',fn($d)=>$d->trips[1]->stops[0]->arrival='24:04'],
];
foreach($cases as [$code,$mutate]){
    $d=json_decode($raw); $mutate($d);
    $r=$v->validate(json_encode($d,JSON_THROW_ON_ERROR));
    check(!$r['valid'] && $r['identity']===null && in_array($code,array_column($r['errors'],'code'),true),$code);
}
$d=json_decode($raw); $d->lines=[6,5];
check($v->validate(json_encode($d))['identity']['line']===5,'first actual line');
$d=json_decode($raw); $d->trips[1]->stops[1]->time='99:59';
check($v->validate(json_encode($d))['valid'],'extended time');
check(!$v->validate('{}')['valid'],'structural gate');
echo "$count chronology checks passed\n";
