<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$v = new Vozaky\StructuralValidator();
$count = 0;
function check(bool $ok, string $label): void {
    global $count;
    if (!$ok) { throw new RuntimeException($label); }
    $count++;
}
$fixtures = glob(__DIR__.'/fixtures/*.json');
check(count($fixtures) === 6, 'fixture count');
foreach ($fixtures as $file) {
    check($v->validate(file_get_contents($file))['valid'], basename($file));
}
$base = json_decode(file_get_contents($fixtures[0]));
$cases = [
    'version'=>fn($d)=>$d->version='3.0',
    'missing'=>function($d){unset($d->public);},
    'extra'=>fn($d)=>$d->vehicles=[],
    'date'=>fn($d)=>$d->date='2026-02-30',
    'lines'=>fn($d)=>$d->lines=[6,6],
    'order'=>fn($d)=>$d->order='58',
    'trips'=>fn($d)=>$d->trips=[],
    'trip extra'=>fn($d)=>$d->trips[0]->type='regular',
    'stop extra'=>fn($d)=>$d->trips[0]->stops[0]->type='regular',
    'name'=>fn($d)=>$d->trips[0]->stops[0]->name='',
    'time'=>fn($d)=>$d->trips[0]->stops[0]->time='24:60',
    'km'=>fn($d)=>$d->trips[0]->stops[0]->km=-1,
    'events'=>fn($d)=>$d->trips[0]->stops[0]->events=['unknown'],
    'duplicate events'=>fn($d)=>$d->trips[0]->stops[0]->events=['chain','chain'],
    'object vs array'=>fn($d)=>$d->trips=(object)['0'=>$d->trips[0]],
];
foreach ($cases as $label=>$mutate) {
    $d=json_decode(json_encode($base, JSON_THROW_ON_ERROR));
    $mutate($d);
    $r=$v->validate(json_encode($d, JSON_THROW_ON_ERROR));
    check(!$r['valid'] && count($r['errors'])>0, $label);
}
foreach (['{','null','[]','{}'] as $raw) {
    check(!$v->validate($raw)['valid'], $raw);
}
echo "$count structural checks passed\n";
