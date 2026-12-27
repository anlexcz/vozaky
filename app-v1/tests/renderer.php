<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use Vozaky\{TimetableBuilder,TimetableRenderer,MileageAggregator};
$n=0;
function check(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;}
foreach(glob(__DIR__.'/fixtures/*.json') as $f){
    $json=file_get_contents($f);
    $d=json_decode($json,true,512,JSON_THROW_ON_ERROR);
    $m=(new TimetableBuilder())->build($d,true);
    $m['mileage']=(new MileageAggregator())->summarize($json);
    $html=(new TimetableRenderer())->render($m);
    $count=0;
    foreach($d['trips'] as $t)$count+=count($t['stops']);
    check(substr_count($html,'class="timetable-part"')===$count,'all occurrences');
    check(substr_count($html,'class="timetable-km"')===$count,'all distances');
    check(substr_count($html,'class="timetable-trip-km"')===count($d['trips']),'all trip totals');
    check(str_contains($html,'tabindex="0"'),'keyboard scroll');
    if(str_contains($f,'04-')){check(str_contains($html,'5 → 6'),'chain');check(str_contains($html,'00:05')&&!str_contains($html,'24:05'),'midnight');}
    if(str_contains($f,'06-'))check(str_contains($html,'? km')&&str_contains($html,'neznámé úseky: 1'),'unknown');
    if(str_contains($f,'05-'))check(str_contains($html,'state-break')&&str_contains($html,'Pobyt 1 min'),'break dwell');
    if(str_contains($f,'02-'))check(str_contains($html,'operation-departure')&&str_contains($html,'operation-return'),'depot');
    if(str_contains($f,'03-'))check(str_contains($html,'operation-transfer'),'transfer');
}
$d['trips'][0]['stops'][0]['name']='<script>alert(1)</script>';
$d['trips'][0]['stops'][0]['note']='<img src=x onerror=alert(1)>';
$html=(new TimetableRenderer())->render((new TimetableBuilder())->build($d,true));
check(!str_contains($html,'<script>')&&!str_contains($html,'<img')&&str_contains($html,'&lt;script&gt;'),'escaping');
$d['note']='<script>private note</script>';
$renderer=new TimetableRenderer();
$html=$renderer->render((new TimetableBuilder())->build($d,true));
check(str_contains($html,'&lt;script&gt;private note&lt;/script&gt;')&&!str_contains($html,'<script>'),'top note escaping');
unset($d['note']);
check(!str_contains($renderer->render((new TimetableBuilder())->build($d,false)),'circulation-note'),'absent note');
foreach(glob(__DIR__.'/fixtures/06-*.json') as $f){
    $json=file_get_contents($f);
    $date=json_decode($json,true)['date'];
    $html=$renderer->renderDayMileage((new MileageAggregator())->summarizeDay($date,[$json]));
    check(str_contains($html,'Uložené oběhy: 1')&&str_contains($html,'neznámé úseky: 1'),'daily unknown mileage');
}
echo "$n renderer checks passed\n";
