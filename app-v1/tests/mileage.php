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
echo "Mileage checks passed\n";
