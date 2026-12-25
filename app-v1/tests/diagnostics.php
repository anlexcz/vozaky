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
foreach ([
    static function($d){$d->order=2147483648;},
    static function($d){$d->trips[0]->id=2147483648;},
    static function($d){$d->lines=range(1,101);},
    static function($d){$d->note=str_repeat('x',4097);},
    static function($d){$d->trips[0]->stops[0]->name=str_repeat('x',257);},
    static function($d){$d->trips=array_fill(0,1001,$d->trips[0]);},
    static function($d){$d->trips[0]->stops=array_fill(0,501,$d->trips[0]->stops[0]);},
    static function($d){$d->trips[0]->stops=array_fill(0,500,$d->trips[0]->stops[0]);$d->trips=array_fill(0,41,$d->trips[0]);},
] as $mutate) {
    $d=json_decode($raw);$mutate($d);
    $r=$v->validate(json_encode($d,JSON_THROW_ON_ERROR));
    check(!$r['valid'] && $r['identity']===null,'resource limit rejects');
}
$r=$v->validate(str_repeat(' ',8*1024*1024+1));
check(!$r['valid'] && $r['errors'][0]['code']==='resource_limit','byte limit');
$d=json_decode($raw);
$stop=(object)['name'=>'Test','time'=>'12:00','km'=>null];
$d->trips=[(object)['id'=>1,'line'=>$d->lines[0],'stops'=>array_merge([(object)['name'=>'Start','time'=>'12:00','km'=>0]],array_fill(0,150,$stop))]];
$d->lines=[$d->lines[0]];
$r=$v->validate(json_encode($d,JSON_THROW_ON_ERROR));
check($r['valid'] && $r['warning_count']===100,'warning cap');
$stop->events=['transfer_end'];
$r=$v->validate(json_encode($d,JSON_THROW_ON_ERROR));
check(!$r['valid'] && $r['error_count']===100,'error cap');
echo "$count diagnostic checks passed\n";
