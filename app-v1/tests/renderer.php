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
    check(preg_match_all('/class="timetable-part(?: [^"]*)?"/',$html)===$count,'all occurrences');
    check(substr_count($html,'class="timetable-km"')===$count,'all distances');
    check(substr_count($html,'class="timetable-trip-km"')===count($d['trips']),'all trip totals');
    check(str_contains($html,'tabindex="0"'),'keyboard scroll');
    check(str_contains($html,'class="timetable-mileage-toggle"')&&str_contains($html,'class="timetable-mileage-footer"'),'admin mileage controls');
    check(str_contains($html,'Příjezd šedě před odjezdem'),'compact time legend');
    check(str_contains($html,'◷ – délka pobytu')&&str_contains($html,'ⓘ – poznámka')&&str_contains($html,'— – čas není znám'),'disclosure and unknown time legend');
    if(str_contains($html,'class="timetable-dwell"'))check(str_contains($html,'<details class="timetable-extra"><summary aria-label="Zobrazit délku pobytu"'),'collapsed dwell');
    // The builder expects already projected data; strip personal events for this public test.
    $publicData=$d;
    foreach($publicData['trips'] as &$trip)foreach($trip['stops'] as &$stop){
        if(isset($stop['events']))$stop['events']=array_values(array_diff($stop['events'],['duty_start','duty_end','break_start','break_end']));
    }
    unset($trip,$stop);
    $publicHtml=(new TimetableRenderer())->render((new TimetableBuilder())->build($publicData,false));
    check(!str_contains($publicHtml,'timetable-mileage-toggle')&&!str_contains($publicHtml,'timetable-mileage-footer')&&!str_contains($publicHtml,'class="timetable-km"'),'public mileage controls absent');
    check(!str_contains($publicHtml,'part-state-personal')&&!str_contains($publicHtml,'part-state-break')&&!str_contains($publicHtml,'part-duty-boundary'),'public duty marks absent');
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
check(str_contains($html,'<details class="timetable-extra"><summary aria-label="Zobrazit poznámku"'),'collapsed note');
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
// Dense synthetic display: repeated stops and alternating directions.
$large=['version'=>'1.0','date'=>'2026-12-31','lines'=>[1],'order'=>1,'public'=>false,'trips'=>[]];
for($i=0;$i<80;$i++){
    $stops=[];
    for($j=0;$j<40;$j++){
        $k=$i%2===0?$j:39-$j;
        $stops[]=['name'=>'Zastávka '.($k%35),'time'=>sprintf('%02d:%02d',intdiv($i*15+$j,60),($i*15+$j)%60)];
    }
    $large['trips'][]=['id'=>$i+1,'line'=>1,'stops'=>$stops];
}
$largeHtml=$renderer->render((new TimetableBuilder())->build($large,false));
check(preg_match_all('/class="timetable-part(?: [^"]*)?"/',$largeHtml)===3200,'dense repeated occurrences');
check(strlen($largeHtml)<8*1024*1024,'dense HTML size budget');
echo "$n renderer checks passed\n";
