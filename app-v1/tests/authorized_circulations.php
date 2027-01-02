<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use Vozaky\{StoragePaths,Storage,Catalog,Role,AuthorizedCirculations,AccessDenied};
$count=0;
function check(bool $ok,string $label):void{global $count;if(!$ok)throw new RuntimeException($label);$count++;}
function denied(callable $fn):bool{try{$fn();return false;}catch(AccessDenied){return true;}}
function cleanup(string $p):void{if(is_link($p)||is_file($p)){unlink($p);return;}if(is_dir($p)){foreach(scandir($p) as $n)if($n!=='.'&&$n!=='..')cleanup($p.DIRECTORY_SEPARATOR.$n);rmdir($p);}}
$b=sys_get_temp_dir().'/vozaky-access-'.bin2hex(random_bytes(8));mkdir($b);mkdir("$b/public");mkdir("$b/storage");
try{
$p=new StoragePaths("$b/storage","$b/public");$s=new Storage($p);$c=new Catalog($p);
$a=new AuthorizedCirculations($s,$c,Role::Admin);$u=new AuthorizedCirculations($s,$c,Role::User);$g=new AuthorizedCirculations($s,$c,Role::Guest);
$d=json_decode(file_get_contents(__DIR__.'/fixtures/05-bp-deleny.json'));
$d->date='2026-12-31';$d->order=58;$d->note='private note';$d->trips[0]->stops[0]->note='private stop';
$l=$d->trips[0]->line;$raw=json_encode($d);$r=$a->save($raw);check($r['status']==='created','create');
check($g->detail($d->date,$l,58)===null,'private direct');
check($g->catalog()['dates']===[],'private date');
check(count($u->catalog()['entries'])===1,'user catalog');
foreach([$g,$u] as $v){
check(denied(fn()=>$v->mileage($d->date,$l,58)),'mileage denied');
check(denied(fn()=>$v->dayMileage($d->date)),'day mileage denied');
check(denied(fn()=>$v->mileage('invalid',0,0)),'permission before validation');
check(denied(fn()=>$v->raw($d->date,$l,58)),'raw denied');
check(denied(fn()=>$v->save($raw)),'import denied');
check(denied(fn()=>$v->save($raw,true)),'update denied');
check(denied(fn()=>$v->delete($d->date,$l,58,$r['hash'])),'delete denied');
check(denied(fn()=>$v->setPublic($d->date,$l,58,true,$r['hash'])),'publish denied');
}
check($g->timetable($d->date,$l,58)===null,'private timetable');
check($u->timetable($d->date,$l,58)!==null,'private user timetable');
check($a->timetable($d->date,$l,58)!==null,'private admin timetable');
$a->setPublic($d->date,$l,58,true,$r['hash']);
foreach([$g,$u,$a] as $i=>$v){
    $model=$v->timetable($d->date,$l,58);
    check($model!==null,'published timetable');
    $html=(new \Vozaky\TimetableRenderer())->render($model);
    check(str_contains($html,'class="mileage-summary"')===($i===2),'HTML summary policy');
    check(str_contains($html,'class="timetable-km"')===($i===2),'HTML distance policy');
    check(str_contains($html,'state-personal')===($i>0),'HTML duty policy');
    check(str_contains($html,'state-break')===($i>0),'HTML break policy');
    check(str_contains($html,'private stop')===($i>0),'HTML note policy');
    check(str_contains($html,'Začátek BP')===($i>0),'HTML event policy');
    check(isset($model['mileage'])===($i===2),'summary policy');
    check(isset($model['note'])===($i>0),'model note policy');
    $events=[];
    foreach($model['columns'] as $column)foreach($column['cells'] as $cell){
        check(array_key_exists('km',$cell)===($i===2),'cell km policy');
        if($i===0)check(!isset($cell['note']),'cell note policy');
        $events=array_merge($events,$cell['events']??[]);
    }
    check(in_array('duty_start',$events,true)===($i>0),'model duty policy');
    check(in_array('break_start',$events,true)===($i>0),'model break policy');
    check($v->timetable('2028-01-01',$l,58)===null,'missing timetable');
    foreach($model['display']['columns'] as $column)foreach($column['cells'] as $cell)foreach($cell['parts'] as $part){
        check(array_key_exists('km',$part)===($i===2),'display km policy');
        check(array_key_exists('incoming_personal',$part)===($i>0),'display incoming policy');
        check(array_key_exists('outgoing_personal',$part)===($i>0),'display outgoing policy');
        if($i===0){
            check(!isset($part['note']),'display note policy');
            check(!array_intersect($part['events']??[],['duty_start','duty_end','break_start','break_end']),'display event policy');
        }
    }
    foreach($model['display']['boundaries'] as $boundary)check(array_key_exists('personal',$boundary)===($i>0),'boundary policy');
    if($i===2)check($model['mileage']===$a->mileage($d->date,$l,58),'same mileage');
}
foreach([$g,$u,$a] as $i=>$v){
$x=$v->detail($d->date,$l,58);check($x!==null,'visible');
check(isset($x['note'])===($i>0),'header note');
check(isset($x['trips'][0]['stops'][0]['note'])===($i>0),'stop note');
$events=[];foreach($x['trips'] as $t)foreach($t['stops'] as $st){
check(array_key_exists('km',$st)===($i===2),'km policy');
$events=array_merge($events,$st['events']??[]);
}
check(in_array('break_start',$events,true)===($i>0),'break policy');
check(in_array('duty_start',$events,true)===($i>0),'duty policy');
check(isset($v->catalog()['issues'])===($i===2),'diagnostics policy');
check(isset($v->catalog()['entries'][0]['status'])===($i===2),'status policy');
}
foreach([$g,$u] as $i=>$v){
    $x=$v->detail($d->date,$l,58);
    $keys=static function(array $actual,array $allowed):bool{return array_diff(array_keys($actual),$allowed)===[];};
    check($keys($x,$i===0?['version','date','lines','order','public','trips']:['version','date','lines','order','public','trips','note']),'detail allowlist');
    foreach($x['trips'] as $trip){
        check($keys($trip,['id','line','stops']),'trip allowlist');
        foreach($trip['stops'] as $stop)check($keys($stop,$i===0?['name','arrival','time','events']:['name','arrival','time','events','note']),'stop allowlist');
    }
    foreach($v->catalog()['entries'] as $entry)check($keys($entry,['date','line','lines','order','public']),'catalog allowlist');
    check($v->detail('2028-01-01',$l,58)===null,'missing detail');
}
check(abs($a->mileage($d->date,$l,58)['personal']['known_km']-9.0)<1e-9,'admin mileage');
check($a->dayMileage($d->date)['circulation_count']===1,'admin day mileage');
check($a->mileage('2028-01-01',$l,58)===null,'missing mileage');
foreach([$g,$u] as $v)check(denied(fn()=>$v->mileage($d->date,$l,58)),'published mileage denied');
check($a->raw($d->date,$l,58)!==null,'admin raw');
$d->date='2027-01-01';$a->save(json_encode($d));
check($g->catalog()['dates']===['2026-12-31'],'hidden dates filtered');
$x=json_decode(file_get_contents(__DIR__.'/fixtures/02-vyjezd-zatah.json'),true);
$x['order']=999;$x['public']=false;
$x['trips'][0]['stops'][0]['depot']=.220;
$x['trips'][0]['stops'][3]['loop']=.306;
$x['trips'][0]['stops'][3]['depot']=.655;
unset($x['trips'][0]['stops'][3]['time']);
$r=$a->save(json_encode($x));
$a->setPublic($x['date'],6,999,true,$r['hash']);
foreach([$g,$u,$a] as $i=>$v){
    $detail=$v->detail($x['date'],6,999);
    check(array_key_exists('depot',$detail['trips'][0]['stops'][0])===($i===2),'technical departure privacy');
    check(array_key_exists('loop',$detail['trips'][0]['stops'][3])===($i===2),'loop privacy');
    $html=(new \Vozaky\TimetableRenderer())->render($v->timetable($x['date'],6,999));
    check(str_contains($html,'Smyčka:')===($i===2),'loop HTML privacy');
    check(str_contains($html,'Depo:')===($i===2),'depot HTML privacy');
}
// VZ-08B.4: catalog rendering, role filtering and chronological grouping.
$renderer = new \Vozaky\CatalogRenderer();
$d->order=59;
$d->public=false;
$a->save(json_encode($d));
$html=$renderer->render($a,[]);
check(str_contains($html,'Leden 2027'),'January group');
check(str_contains($html,'Prosinec 2026'),'December group');
check(strpos($html,'Leden 2027')<strpos($html,'Prosinec 2026'),'descending months');
check(substr_count($renderer->render($a,['date'=>'2027-01-01']),'class="catalog-day"')===1,'same day grouped');
check(str_contains($html,'/2027-01-01/'.$l.'-59'),'second circulation link');
check(!str_contains($renderer->render($g,[]),'/2027-01-01/'.$l.'-59'),'private catalog HTML');
$filtered=$renderer->render($a,['date'=>'2027-01-01','order'=>'59']);
check(str_contains($filtered,'Filtry (2 aktivní)'),'active filter count');
check(str_contains($filtered,'/2027-01-01/'.$l.'-59'),'filtered link');
check(!str_contains($filtered,'/2027-01-01/'.$l.'-58'),'excluded link');
check(str_contains($renderer->render($a,['date'=>'2028-01-01']),'catalog-empty'),'empty filter');
check(str_contains($filtered,'<details class="catalog-filter-panel">'),'collapsed filters');
// Synthetic year of private circulations, isolated in temporary storage.
$d->order=601;
$d->public=false;
$start=new DateTimeImmutable('2029-01-01');
for($i=0;$i<365;$i++){
    $d->date=$start->modify('+'.$i.' days')->format('Y-m-d');
    $result=$a->save(json_encode($d));
    check($result['status']==='created','annual fixture created');
}
$annual=$renderer->render($a,[]);
check(substr_count($annual,'-'.$d->order.'">')===365,'annual catalog complete');
check(strpos($annual,'Prosinec 2029')<strpos($annual,'Leden 2029'),'annual month ordering');
check(!str_contains($renderer->render($g,[]),'2029'),'annual private records hidden');
$annualFiltered=$renderer->render($a,['date'=>'2029-06-15','order'=>'601']);
check(substr_count($annualFiltered,'class="catalog-day"')===1,'annual date filter');
check(str_contains($annualFiltered,'/2029-06-15/'.$l.'-601'),'annual filtered destination');
// VZ-08E.6A: verify lossless adaptive projection for each role.
foreach ([$g,$u,$a] as $i=>$v) {
    $model=$v->timetable($x['date'],6,999);
    $display=$model['display'];
    check(isset($model['adaptive']),'integrated adaptive model available');
    $adaptive=$model['adaptive'];
    $adaptiveHtml=(new \Vozaky\TimetableRenderer())->render($model,true);
    check(substr_count($adaptiveHtml,'class="timetable-scroll"')===count($adaptive['blocks']),'adaptive rendered block count');
    check(substr_count($adaptiveHtml,'class="timetable-legend"')===1,'adaptive shared legend');
    check(substr_count($adaptiveHtml,'class="mileage-summary"')===($i===2?1:0),'adaptive shared mileage privacy');
    check(str_contains($adaptiveHtml,'class="timetable-mileage-toggle"')===($i===2),'adaptive mileage control privacy');
    check(str_contains($adaptiveHtml,'legend-personal')===($i>0),'adaptive personal legend privacy');
    foreach ($adaptive['blocks'] as $index=>$block) {
        $region=$index===0?'timetable-region':'timetable-region-'.($index+1);
        check(substr_count($adaptiveHtml,'id="'.$region.'"')===1,'adaptive unique region');
    }

    check($adaptive===(new \Vozaky\AdaptiveTimetable())->build($display),'integrated adaptive matches authorized display');
    $expected=[];$actual=[];$ordinal=0;
    foreach ($display['columns'] as $column) {
        ksort($column['cells'],SORT_NUMERIC);
        foreach ($column['cells'] as $row=>$cell) {
            $expected[]=[$display['rows'][$row]['name'],$cell];
        }
    }
    foreach ($adaptive['blocks'] as $block) {
        foreach ($block['columns'] as $column) {
            check($column['ordinal']===$ordinal++,'adaptive chronological column');
            check(isset($column['personal_edges'])===($i>0),'adaptive personal privacy');
            if ($column['direction']===-1) krsort($column['cells'],SORT_NUMERIC);
            else ksort($column['cells'],SORT_NUMERIC);
            foreach ($column['cells'] as $row=>$cell) {
                $actual[]=[$block['names'][$row],$cell];
                foreach ($cell['parts'] as $part) {
                    check(!isset($part['km'])||$i===2,'adaptive km privacy');
                }
            }
        }
    }
    check($actual===$expected,'adaptive lossless chronological cells');
    check(count($adaptive['boundaries'])===count($display['boundaries']),'adaptive boundary count');
    foreach ($adaptive['boundaries'] as $j=>$boundary) {
        foreach (['from','to'] as $side) {
            $p=$boundary[$side.'_position'];
            check($p!==null,'adaptive boundary position');
            $cell=$adaptive['blocks'][$p['block']]['columns'][$p['column']]['cells'][$p['row']];
            check(count(array_filter($cell['parts'],static fn($part)=>$part['trip_id']===$boundary[$side.'_trip_id']&&$part['stop_index']===$p['stop_index']))===1,'adaptive boundary occurrence');
        }
        unset($boundary['from_position'],$boundary['to_position']);
        check($boundary===$display['boundaries'][$j],'adaptive boundary metadata');
    }
}
// VZ-08E.6B: isolated route alignment scenarios.
$adaptiveFixture=static function(array $routes):array {
    $rows=[];$columns=[];
    foreach ($routes as $id=>$route) {
        $cells=[];
        foreach ($route as $j=>$name) {
            $row=count($rows);
            $rows[]=['name'=>$name];
            $cells[$row]=['parts'=>[['trip_id'=>(string)$id,'stop_index'=>$j]],'first'=>$j===0,'last'=>$j===count($route)-1];
        }
        $columns[]=['trip_ids'=>[(string)$id],'lines'=>[17],'cells'=>$cells];
    }
    return (new \Vozaky\AdaptiveTimetable())->build(['rows'=>$rows,'columns'=>$columns,'boundaries'=>[]]);
};
$layout=$adaptiveFixture([['A','B','C','D'],['D','C','B','A']]);
check(count($layout['blocks'])===1,'opposite direction shared block');
check($layout['blocks'][0]['columns'][1]['direction']===-1,'reverse direction');
check(array_keys($layout['blocks'][0]['columns'][1]['cells'])===[3,2,1,0],'reverse row mapping');
$layout=$adaptiveFixture([['A','B','C','D'],['D','C','X','B','A']]);
check(count($layout['blocks'])===1,'one way stop shared block');
check($layout['blocks'][0]['names']===['A','B','X','C','D'],'one way stop order');
check(array_keys($layout['blocks'][0]['columns'][0]['cells'])===[0,1,3,4],'existing column remapped');
$layout=$adaptiveFixture([['A','B','C','D','E'],['A','B','X','D','E']]);
check(count($layout['blocks'])===2,'competing branches separated');
$layout=$adaptiveFixture([['A','B','C','B','D'],['D','B','C','B','A']]);
check(count($layout['blocks'])===1,'repeated stop reverse shared block');
check($layout['blocks'][0]['names']===['A','B','C','B','D'],'repeated occurrences retained');
check(array_keys($layout['blocks'][0]['columns'][1]['cells'])===[4,3,2,1,0],'repeated reverse mapping');
$layout=$adaptiveFixture([['A','B','C','B','D'],['B','D','E']]);
check(count($layout['blocks'])===2,'ambiguous repeated variant separated');
$layout=$adaptiveFixture([['A','B','A'],['A','B','A']]);
check(count($layout['blocks'])===2,'palindromic direction ambiguous');
// VZ-08E.6G: unequal repeated occurrences in an anchored gap.
$routes=[['A','B','C','D','X','E','F','G','H','I','J'],['J','I','H','G','F','E','X','X','D','C','B','A']];
$layout=$adaptiveFixture($routes);
check(count($layout['blocks'])===1,'unequal repeated anchored gap shared block');
check($layout['blocks'][0]['columns'][1]['direction']===-1,'unequal repeated reverse direction');
foreach ($layout['blocks'][0]['columns'] as $i=>$column) {
    $actual=[];
    foreach ($column['cells'] as $row=>$cell) $actual[]=$layout['blocks'][0]['names'][$row];
    check($actual===$routes[$i],'unequal repeated route lossless');
}
// VZ-08E.6I: distinguish absent and untimed rows, preserve operation endpoints.
$rows=array_map(static fn($name)=>['name'=>$name],['Depot','A','B','C','D','E']);
$makeColumn=static function(array $indices,bool $technical):array {
    $cells=[];
    foreach ($indices as $j=>$row) {
        $part=['trip_id'=>$technical?'tech':'regular','stop_index'=>$j,'time'=>$row===2?null:'05:00'];
        if ($technical) {
            $part['incoming_operation']=$j>0?'departure':null;
            $part['outgoing_operation']=$j<count($indices)-1?'departure':null;
        }
        $cells[$row]=['parts'=>[$part],'first'=>$j===0,'last'=>$j===count($indices)-1];
    }
    return ['trip_ids'=>[$technical?'tech':'regular'],'lines'=>[17],'cells'=>$cells];
};
$display=['rows'=>$rows,'columns'=>[$makeColumn([0,1,2,3,4,5],true),$makeColumn([2,4,5],false)],'boundaries'=>[]];
$layout=(new \Vozaky\AdaptiveTimetable())->build($display);
check(count($layout['blocks'])===1,'technical and regular compatible block');
$block=$layout['blocks'][0];
check($block['columns'][1]['row_states']===['outside','outside','untimed','unlisted','timed','timed'],'row presence states');
check($block['collapsible_ranges']===[['start'=>1,'end'=>1],['start'=>3,'end'=>3]],'exclusive operation interiors only');
$display['columns'][0]['cells'][1]['parts'][0]['note']='Keep visible';
$display['columns'][0]['cells'][3]['parts'][0]['events']=['duty_start'];
$layout=(new \Vozaky\AdaptiveTimetable())->build($display);
check($layout['blocks'][0]['collapsible_ranges']===[],'notes and events prevent collapse');
// VZ-08F.3C: chronological headings, reverse arrows and line changes.
$headingLayout=$adaptiveFixture([['A','B','C'],['C','B','A'],['A','B','C'],['C','B','A']]);
$headingLayout['blocks'][0]['columns'][2]['lines']=[93];
$headingLayout['blocks'][0]['columns'][3]['lines']=[93];
$headingHtml=(new \Vozaky\TimetableRenderer())->render(['display'=>['columns'=>[],'boundaries'=>[]],'adaptive'=>$headingLayout],true);
check(substr_count($headingHtml,'class="timetable-header-line"')===2,'line labels only on change');
check(substr_count($headingHtml,'>↓</span>')===2,'forward arrows');
check(substr_count($headingHtml,'>↑</span>')===2,'reverse arrows');
check(str_contains($headingHtml,'aria-label="Linka 17, směr Nahoru"'),'repeated line accessible');
check(str_contains($headingHtml,'aria-label="Linka 93, směr Nahoru"'),'changed line accessible');
// VZ-08F.5E: personal projection preserves the duty interval and relief.
$scopeRows=[];$scopeCells=[];
$states=['outside','personal','break','personal','outside','outside'];
foreach ($states as $j=>$state) {
    $scopeRows[]=['name'=>'Stop '.$j];
    $scopeCells[$j]=['first'=>$j===0,'last'=>$j===5,'parts'=>[[
        'trip_id'=>'scope','line'=>17,'stop_index'=>$j,'time'=>'05:0'.$j,'km'=>$j===3?null:0.125,
        'incoming_personal'=>$j===0?null:$states[$j-1],'outgoing_personal'=>$state
    ]]];
}
$scopeDisplay=['rows'=>$scopeRows,'columns'=>[['trip_ids'=>['scope'],'lines'=>[17],'cells'=>$scopeCells]],'boundaries'=>[]];
$projector=new \Vozaky\PersonalTimetable();
$projection=$projector->build($scopeDisplay);
check($projection!==null,'personal projection exists');
check(array_keys($projection['columns'][0]['cells'])===[1,2,3,4],'exact duty interval');
check($projection['columns'][0]['cells'][2]['parts'][0]['outgoing_personal']==='break','relief preserved');
check($projection['columns'][0]['cells'][1]['first']&&$projection['columns'][0]['cells'][4]['last'],'clipped endpoints');
check(count($scopeDisplay['columns'][0]['cells'])===6,'full display unchanged');
check(!array_key_exists('km',$projection['columns'][0]['cells'][1]['parts'][0]),'incoming approach distance omitted');
check($scopeDisplay['columns'][0]['cells'][1]['parts'][0]['km']===0.125,'original approach distance retained');
check($projection['columns'][0]['cells'][2]['parts'][0]['km']===0.125,'personal distance retained');
check(array_key_exists('km',$projection['columns'][0]['cells'][3]['parts'][0])&&$projection['columns'][0]['cells'][3]['parts'][0]['km']===null,'unknown relief distance retained');
check($projection['columns'][0]['cells'][4]['parts'][0]['km']===0.125,'last incoming personal distance retained');

// VZ-08F.8C.3: local distances at duty boundaries.
$local=$scopeDisplay;
foreach ([1,2,3,4] as $j) {
    $local['columns'][0]['cells'][$j]['parts'][0]['loop']=0.2;
    $local['columns'][0]['cells'][$j]['parts'][0]['depot']=null;
}
$localProjection=$projector->build($local);
foreach ([1,2,3] as $j) {
    $p=$localProjection['columns'][0]['cells'][$j]['parts'][0];
    check($p['loop']===0.2 && array_key_exists('depot',$p) && $p['depot']===null,'local distance inside duty interval retained');
}
$p=$localProjection['columns'][0]['cells'][4]['parts'][0];
check(!array_key_exists('loop',$p)&&!array_key_exists('depot',$p),'post-duty local distances omitted');
check($local['columns'][0]['cells'][4]['parts'][0]['loop']===0.2,'full local distance unchanged');
$local['columns'][0]['cells'][4]['parts'][0]['events']=['duty_end','return_end'];
$nonFinal=$projector->build($local);
check(!array_key_exists('loop',$nonFinal['columns'][0]['cells'][4]['parts'][0]),'non-final return does not override duty boundary');
unset($local['columns'][0]['cells'][5]);
$final=$projector->build($local);
$p=$final['columns'][0]['cells'][4]['parts'][0];
check($p['loop']===0.2 && array_key_exists('depot',$p) && $p['depot']===null,'final return local distances retained');

foreach ($scopeDisplay['columns'][0]['cells'] as &$cell) {
    unset($cell['parts'][0]['incoming_personal'],$cell['parts'][0]['outgoing_personal']);
}
unset($cell);
check($projector->build($scopeDisplay)===null,'unauthorized personal projection unavailable');
check($projector->build($g->timetable($x['date'],6,999)['display'])===null,'guest model has no personal scope');
echo "$count authorized circulation checks passed\n";
}finally{cleanup($b);}
