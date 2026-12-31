<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$d=json_decode(file_get_contents(__DIR__.'/fixtures/01-bezny.json'),true,512,JSON_THROW_ON_ERROR);
$base=$d['trips'];$d['trips']=[];
for($i=0;$i<30;$i++){foreach($base as $t){$t['id']=count($d['trips'])+1;$d['trips'][]=$t;}}
$m=(new \Vozaky\TimetableBuilder())->build($d,true);
// Synthetic layout stress test: repeated trips are not a validated circulation.
$zero=['known_km'=>0,'unknown_segments'=>0,'complete'=>true];
$m['mileage']=['total'=>$zero,'personal'=>$zero,'break'=>$zero,'lines'=>[],'groups'=>[],'trips'=>[],'personal_trips'=>[]];
foreach($d['trips'] as $t){$m['mileage']['trips'][$t['id']]=$zero;$m['mileage']['personal_trips'][$t['id']]=$zero;}
echo '<!doctype html><html lang="cs"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>body{margin:8px;background:#222428}';
echo file_get_contents(dirname(__DIR__).'/viewer/design.css');
echo preg_replace('~^@import[^;]+;~','',file_get_contents(dirname(__DIR__).'/admin/admin.css'));
echo preg_replace('~^@import[^;]+;~','',file_get_contents(dirname(__DIR__).'/viewer/timetable.css'));
echo '</style><body><main><div class="viewer-detail" data-scroll-key="test-preview">'.(new \Vozaky\TimetableRenderer())->render($m).'</div></main></body></html>';
