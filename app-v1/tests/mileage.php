<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$a = new Vozaky\MileageAggregator();
function check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
}
$expected = [2.3,4.0,4.0,3.0,15.0];
foreach (glob(__DIR__.'/fixtures/*.json') as $i=>$file) {
    $r = $a->summarize(file_get_contents($file));
    if ($i < 5) {
        check(abs($r['total']['known_km']-$expected[$i])<1e-9, basename($file));
        check($r['total']['complete'], 'complete');
    } else {
        check(!$r['total']['complete'] && $r['total']['unknown_segments']===1, 'unknown');
    }
    check(abs(array_sum(array_column($r['trips'],'known_km'))-$r['total']['known_km'])<1e-9,'trip partition');
    check(array_sum(array_column($r['trips'],'unknown_segments'))===$r['total']['unknown_segments'],'unknown partition');
}
$d = json_decode(file_get_contents(__DIR__.'/fixtures/04-retezeni-pulnoc.json'),true);
$d['trips'][1]['stops'][0]['km']=0.12345;
$r=$a->summarize(json_encode($d,JSON_THROW_ON_ERROR));
check(abs($r['trips'][2]['known_km']-2.12345)<1e-9,'boundary belongs to destination trip');
check(abs($r['total']['known_km']-3.12345)<1e-9,'no premature rounding');
$d['trips'][1]['stops'][0]['km']=null;
$r=$a->summarize(json_encode($d,JSON_THROW_ON_ERROR));
check($r['trips'][1]['complete'] && !$r['trips'][2]['complete'],'unknown boundary');
try { $a->summarize('{}'); throw new RuntimeException('invalid accepted'); }
catch (InvalidArgumentException $e) {}
$d=json_decode(file_get_contents(__DIR__.'/fixtures/05-bp-deleny.json'),true);
$r=$a->summarize(json_encode($d,JSON_THROW_ON_ERROR));
check(abs($r['personal']['known_km']-9.0)<1e-9,'split duty');
check(abs($r['break']['known_km']-2.0)<1e-9,'break distance');
check($r['personal']['complete'],'personal complete');
$d['trips'][0]['stops'][2]['km']=null;
$r=$a->summarize(json_encode($d,JSON_THROW_ON_ERROR));
check(!$r['total']['complete'] && $r['personal']['complete'] && !$r['break']['complete'],'unknown during break');
$d['trips'][0]['stops'][1]['km']=null;
$r=$a->summarize(json_encode($d,JSON_THROW_ON_ERROR));
check(!$r['personal']['complete'] && $r['personal']['unknown_segments']===1,'unknown during duty');
$d=json_decode(file_get_contents(__DIR__.'/fixtures/04-retezeni-pulnoc.json'),true);
$r=$a->summarize(json_encode($d,JSON_THROW_ON_ERROR));
check(abs($r['personal']['known_km']-3.0)<1e-9,'duty across midnight and chain');
$d['trips'][0]['stops'][1]['events']=['chain','break_end','break_start'];
$r=$a->summarize(json_encode($d,JSON_THROW_ON_ERROR));
check(abs($r['personal']['known_km']-3.0)<1e-9 && $r['break']['known_km']===0.0,'stationary break');
$d['trips'][0]['stops'][1]['events']=['chain','break_start'];
$d['trips'][1]['stops'][0]['events']=['break_end'];
$d['trips'][1]['stops'][0]['km']=0.25;
$r=$a->summarize(json_encode($d,JSON_THROW_ON_ERROR));
check(abs($r['break']['known_km']-0.25)<1e-9 && abs($r['personal']['known_km']-3.0)<1e-9,'break across trip boundary');
$d['trips'][0]['stops'][0]['events']=[];
unset($d['trips'][0]['stops'][0]['events'],$d['trips'][1]['stops'][0]['events'],$d['trips'][1]['stops'][1]['events']);
$d['trips'][0]['stops'][1]['events']=['chain'];
$r=$a->summarize(json_encode($d,JSON_THROW_ON_ERROR));
check($r['personal']['known_km']===0.0 && $r['personal']['complete'],'no duty');
$chain=file_get_contents(__DIR__.'/fixtures/04-retezeni-pulnoc.json');
$r=$a->summarize($chain);
check(count($r['groups'])===1 && $r['groups'][0]['lines']===[5,6],'chain group');
check(abs($r['lines'][5]['total']['known_km']-1.0)<1e-9,'line 5');
check(abs($r['lines'][6]['personal']['known_km']-2.0)<1e-9,'line 6 personal');
$d=json_decode($chain,true);
$d['trips'][0]['stops'][1]['events']=['duty_end'];
$d['trips'][1]['stops'][0]['events']=['duty_start'];
$r=$a->summarize(json_encode($d,JSON_THROW_ON_ERROR));
check(count($r['groups'])===2,'unchained line change');
$unknown=json_decode(file_get_contents(__DIR__.'/fixtures/06-neuplny.json'),true);
$unknown['order']=59;
$unknown=json_encode($unknown,JSON_THROW_ON_ERROR);
$day=$a->summarizeDay('2026-12-31',[$chain,$unknown]);
check($day['circulation_count']===2 && !$day['total']['complete'],'day incomplete');
check(abs($day['total']['known_km']-3.0)<1e-9 && $day['personal']['unknown_segments']===1,'day known subtotal');
check($day['lines'][5]['total']['complete'] && !$day['lines'][6]['total']['complete'],'day line completeness');
foreach ([['2026-12-31',[$chain,$chain]],['2026-12-30',[$chain]]] as [$date,$items]) {
    try { $a->summarizeDay($date,$items); throw new RuntimeException('invalid day accepted'); }
    catch (InvalidArgumentException $e) {}
}
foreach(glob(__DIR__.'/fixtures/*.json') as $f) {
    $r=$a->summarize(file_get_contents($f));
    foreach(['total','personal','break'] as $key) foreach(['lines','groups'] as $partition) {
        check(abs(array_sum(array_map(fn($v)=>$v[$key]['known_km'],$r[$partition]))-$r[$key]['known_km'])<1e-9,'partition km');
        check(array_sum(array_map(fn($v)=>$v[$key]['unknown_segments'],$r[$partition]))===$r[$key]['unknown_segments'],'partition unknown');
    }
}
// VZ-05E: distances are data, not notes visible to ordinary users.
$d=json_decode($chain,true);
foreach (['3,000 km','655 m','0.655km','2 kilometry'] as $note) {
    $d['note']=$note;
    $v=(new Vozaky\Validator())->validate(json_encode($d,JSON_THROW_ON_ERROR));
    check(!$v['valid'] && in_array('distance_in_note',array_column($v['errors'],'code'),true),'root distance note');
}
$d['note']='Pobyt 5 min, linka 93.';
$d['trips'][1]['stops'][0]['note']='Smyčka 402 m.';
$v=(new Vozaky\Validator())->validate(json_encode($d,JSON_THROW_ON_ERROR));
check(!$v['valid'] && in_array('/trips/1/stops/0/note',array_column($v['errors'],'path'),true),'stop distance note');
$d['trips'][1]['stops'][0]['note']='Smyčka dle číselníku.';
$d['trips'][1]['stops'][0]['km']=0.402;
$r=$a->summarize(json_encode($d,JSON_THROW_ON_ERROR));
check(abs($r['total']['known_km']-3.402)<1e-9,'distance in km only');
$d=json_decode(file_get_contents(__DIR__.'/fixtures/02-vyjezd-zatah.json'),true);
$d['trips'][0]['stops'][0]['depot']=0.220;
$d['trips'][0]['stops'][3]['depot']=0.655;
$d['trips'][0]['stops'][3]['loop']=0.306;
$r=$a->summarize(json_encode($d));
check(abs($r['total']['known_km']-5.181)<1e-9,'technical total');
check(abs($r['personal']['known_km']-5.181)<1e-9,'final loop and depot personal');
check(abs($r['trips'][1]['known_km']-5.181)<1e-9,'technical trip');
check(abs($r['lines'][6]['total']['known_km']-5.181)<1e-9,'technical line');
check(abs($r['groups'][0]['total']['known_km']-5.181)<1e-9,'technical group');
check(abs($a->summarizeDay($d['date'],[json_encode($d)])['total']['known_km']-5.181)<1e-9,'technical day');
$d['trips'][0]['stops'][3]['depot']=null;
$r=$a->summarize(json_encode($d));
check($r['total']['unknown_segments']===1 && $r['personal']['unknown_segments']===1,'unknown depot');
$d['trips'][0]['stops'][2]['events'][]='duty_end';
$d['trips'][0]['stops'][3]['events']=['return_end'];
$d['trips'][0]['stops'][2]['loop']=0.4;
$r=$a->summarize(json_encode($d));
check(abs($r['personal']['known_km']-3.220)<1e-9 && $r['personal']['complete'],'loop after duty end excluded');
echo "Mileage checks passed\n";
