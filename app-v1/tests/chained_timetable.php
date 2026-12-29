<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use Vozaky\{TimetableBuilder,MileageAggregator,Validator};
$n=0;
function check(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;}
function fixture(string $name):array{return json_decode(file_get_contents(__DIR__.'/fixtures/'.$name.'.json'),true,512,JSON_THROW_ON_ERROR);}
function parts(array $m):array{
    $out=[];
    foreach($m['columns'] as $c)foreach($c['cells'] as $row=>$cell)foreach($cell['parts'] as $p)$out[]=$p+['name'=>$m['rows'][$row]['name']];
    return $out;
}
$b=new TimetableBuilder();
foreach(glob(__DIR__.'/fixtures/*.json') as $f){
    $json=file_get_contents($f);
    $d=json_decode($json,true,512,JSON_THROW_ON_ERROR);
    $m=$b->build($d,true)['display'];$p=parts($m);$i=0;
    $personal=0.0;$break=0.0;$unknown=0;
    foreach($d['trips'] as $t)foreach($t['stops'] as $j=>$s){
        $x=$p[$i++];
        check($x['trip_id']===$t['id']&&$x['stop_index']===$j,'source identity');
        foreach($s as $k=>$v)check(array_key_exists($k,$x)&&$x[$k]===$v,'preserved '.$k);
        if($x['incoming_personal']==='personal'){
            if($x['km']===null)$unknown++;else $personal+=$x['km'];
        }
        if($x['incoming_personal']==='break')$break+=$x['km']??0;
    }
    check($i===count($p),'no duplicated occurrences');
    check(count($m['boundaries'])===count($d['trips'])-1,'boundary count');
    $r=(new MileageAggregator())->summarize($json);
    check(abs($personal-$r['personal']['known_km'])<1e-9&&$unknown===$r['personal']['unknown_segments'],'personal mileage parity');
    check(abs($break-$r['break']['known_km'])<1e-9,'break mileage parity');
}
$d=fixture('04-retezeni-pulnoc');$m=$b->build($d,true)['display'];
check(count($m['columns'])===1,'chain single column');
check($m['columns'][0]['lines']===[5,6],'chain lines');
check(count($m['rows'])===3&&count($m['columns'][0]['cells'][1]['parts'])===2,'shared stop');
check($m['boundaries'][0]['interval_minutes']===0,'midnight chain interval');
$d['trips'][1]['stops'][0]['name']='X';
check(count($b->build($d,true)['display']['rows'])===4,'different chain names retained');
$d=fixture('01-bezny');$m=$b->build($d,true)['display'];
check(count($m['columns'])===2,'ordinary turnaround separate');
check($m['boundaries'][0]['interval_minutes']===10&&$m['boundaries'][0]['same_name'],'turnaround interval');
check(parts($m)[2]['km']===0.2,'loop distance retained');
check(!array_key_exists('km',$m['boundaries'][0]),'no duplicate boundary km');
$d=fixture('02-vyjezd-zatah');$p=parts($b->build($d,true)['display']);
check(array_column($p,'incoming_operation')===[null,'departure',null,'return'],'operation incoming');
check(array_column($p,'outgoing_operation')===['departure',null,'return',null],'operation outgoing');
$d=fixture('03-prejezd');$m=$b->build($d,true)['display'];
check(count($m['columns'])===2&&$m['boundaries'][0]['operation']==='transfer','transfer separate');
$d=fixture('05-bp-deleny');$p=parts($b->build($d,true)['display']);
check(array_column($p,'incoming_personal')===[null,'personal','break','personal','outside','personal'],'personal incoming');
check(array_column($p,'outgoing_personal')===['personal','break','personal','outside','personal','outside'],'personal outgoing');
check($p[1]['dwell_minutes']===1,'arrival dwell');
$d=fixture('04-retezeni-pulnoc');
$d['trips'][0]['stops'][1]['events'][]='break_start';
$d['trips'][1]['stops'][0]['events']=['break_end'];
$d['trips'][1]['stops'][0]['km']=0.25;
check((new Validator())->validate(json_encode($d))['valid'],'valid chain break');
$m=$b->build($d,true)['display'];
check($m['boundaries'][0]['personal']==='break','break across chain');
check(parts($m)[2]['incoming_personal']==='break'&&parts($m)[2]['outgoing_personal']==='personal','break boundary states');
// VZ-05D: explicit chain, transfer and plain line change remain distinct.
$d=fixture('04-retezeni-pulnoc');
$d['lines']=[5,6,93];
$d['trips'][1]['stops'][1]['events']=['transfer_start'];
$d['trips'][]=['id'=>3,'line'=>93,'stops'=>[
    ['name'=>'D','time'=>'24:30','km'=>0.75,'events'=>['transfer_end']],
    ['name'=>'E','time'=>'24:45','km'=>1.25,'events'=>['duty_end']],
]];
$json=json_encode($d,JSON_THROW_ON_ERROR);
check((new Validator())->validate($json)['valid'],'chain followed by transfer');
$m=$b->build($d,true)['display'];
check(count($m['columns'])===2,'chain and transfer separate columns');
check($m['columns'][0]['lines']===[5,6]&&$m['columns'][1]['lines']===[93],'chain group retained');
check($m['boundaries'][1]['operation']==='transfer'&&!$m['boundaries'][1]['chain'],'transfer boundary not chain');
$r=(new MileageAggregator())->summarize($json);
check(count($r['groups'])===2&&$r['groups'][0]['lines']===[5,6]&&$r['groups'][1]['lines']===[93],'transfer mileage groups');
check(abs($r['total']['known_km']-5.0)<1e-9&&abs($r['personal']['known_km']-5.0)<1e-9,'transfer distance counted once');
$d=fixture('04-retezeni-pulnoc');
$d['lines']=[10,93];$d['trips'][0]['line']=10;$d['trips'][1]['line']=93;
unset($d['trips'][0]['stops'][1]['events']);
$json=json_encode($d,JSON_THROW_ON_ERROR);
check((new Validator())->validate($json)['valid'],'plain line change valid');
$m=$b->build($d,true)['display'];
check(count($m['columns'])===2&&!$m['boundaries'][0]['chain']&&$m['boundaries'][0]['operation']===null,'plain change not inferred as chain or transfer');
$r=(new MileageAggregator())->summarize($json);
check(count($r['groups'])===2&&abs($r['total']['known_km']-3.0)<1e-9,'plain change separate mileage groups');
echo "$n chained timetable checks passed\n";
