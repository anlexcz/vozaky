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
echo "Mileage checks passed\n";
