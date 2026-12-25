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
$raw=file_get_contents(__DIR__.'/fixtures/01-bezny.json');
$r=$v->validate($raw);
check($r['valid'] && $r['status']==='valid' && $r['identity']!==null,'valid');
check($r['error_count']===0 && $r['warning_count']===0,'empty counts');
$d=json_decode($raw);
$d->trips[0]->stops[1]->km=null;
$r=$v->validate(json_encode($d));
check($r['valid'] && $r['status']==='warning' && $r['identity']!==null,'warning permits import');
check($r['warning_count']===1 && $r['warnings'][0]['severity']==='warning','warning count');
check($r['warnings'][0]['path']==='/trips/0/stops/1/km','warning pointer');
$d->trips[0]->stops[0]->km=1;
$r=$v->validate(json_encode($d));
check(!$r['valid'] && $r['status']==='invalid' && $r['identity']===null,'error blocks import');
check($r['error_count']===1 && $r['warning_count']===1,'mixed diagnostics');
check($r['errors'][0]['severity']==='error' && $r['errors'][0]['code']==='first_km','error code');
$r=$v->validate('{');
check($r['status']==='invalid' && $r['errors'][0]['code']==='invalid_json','invalid syntax');
check($r['errors'][0]['path']==='' && isset($r['errors'][0]['detail']),'syntax detail');
$d=json_decode($raw);unset($d->public);
$r=$v->validate(json_encode($d));
check($r['status']==='invalid' && $r['errors'][0]['code']==='schema_violation','schema diagnostic');
check(isset($r['errors'][0]['detail']),'schema detail');
$d=json_decode($raw);$d->trips[0]->stops[1]->time='00:00';
$r=$v->validate(json_encode($d));
check($r['status']==='invalid' && in_array('chronology',array_column($r['errors'],'code'),true),'chronology diagnostic');
$d=json_decode($raw);$d->trips[0]->stops[0]->events=['transfer_end'];
$r=$v->validate(json_encode($d));
check($r['status']==='invalid' && in_array('operation_unmatched_end',array_column($r['errors'],'code'),true),'operation diagnostic');
echo "$count diagnostic checks passed\n";
