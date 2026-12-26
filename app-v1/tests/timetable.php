<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use Vozaky\{TimetableBuilder,Validator};
$n=0;
function check(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;}
$b=new TimetableBuilder();
function verify(array $d,array $m):void{
    check(count($d['trips'])===count($m['columns']),'column count');
    check(count(array_unique(array_column($m['rows'],'id')))===count($m['rows']),'unique row ids');
    foreach($d['trips'] as $i=>$t){
        $c=$m['columns'][$i];
        check($c['trip_id']===$t['id']&&$c['line']===$t['line'],'column identity');
        check(count($c['cells'])===count($t['stops']),'occurrence count');
        $prev=-1;$j=0;
        foreach($c['cells'] as $row=>$cell){
            $s=$t['stops'][$j];
            check($row>$prev,'row order');
            check($m['rows'][$row]['name']===$s['name'],'stop name');
            check($cell['stop_index']===$j,'stop index');
            check($cell['first']===($j===0)&&$cell['last']===($j===count($t['stops'])-1),'endpoints');
            foreach(['time','arrival','events','note','km'] as $key){
                check(array_key_exists($key,$s)===array_key_exists($key,$cell),'field presence '.$key);
                if(array_key_exists($key,$s))check($s[$key]===$cell[$key],'field value '.$key);
            }
            if(isset($s['arrival'])){
                $minutes=static function(string $v):int{[$h,$m]=explode(':',$v);return (int)$h*60+(int)$m;};
                check($cell['dwell_minutes']===$minutes($s['time'])-$minutes($s['arrival']),'dwell');
            }else check(!isset($cell['dwell_minutes']),'no invented dwell');
            $prev=$row;$j++;
        }
    }
}
foreach(glob(__DIR__.'/fixtures/*.json') as $f){
    $json=file_get_contents($f);
    check((new Validator())->validate($json)['valid'],'valid fixture');
    $d=json_decode($json,true,512,JSON_THROW_ON_ERROR);
    $m=$b->build($d);verify($d,$m);
    check($m===$b->build($d),'deterministic');
}
$routes=[['A','B','C','D'],['A','B','X','C','D'],['D','C','B','A'],['A','B','A','B','D'],['Z'],['A','C','D']];
$d=['trips'=>[]];
foreach($routes as $i=>$route){
    $stops=[];
    foreach($route as $j=>$name)$stops[]=['name'=>$name,'time'=>sprintf('%02d:%02d',23+$i,$j)];
    $d['trips'][]=['id'=>$i+1,'line'=>17,'stops'=>$stops];
}
verify($d,$b->build($d));
$m=$b->build(['trips'=>array_slice($d['trips'],0,2)]);
check(array_column($m['rows'],'name')===['A','B','X','C','D'],'detour insertion');
check(!isset($m['columns'][0]['cells'][2]),'sparse skipped stop');
$d=['trips'=>[['id'=>1,'line'=>6,'stops'=>[['name'=>'A','arrival'=>'23:59','time'=>'24:02','km'=>null],['name'=>'A','time'=>'24:03','km'=>0]]]]];
$m=$b->build($d);verify($d,$m);
check($m['columns'][0]['cells'][0]['dwell_minutes']===3,'midnight dwell');
check(count($m['rows'])===2,'repeat same name');
echo "$n timetable checks passed\n";
