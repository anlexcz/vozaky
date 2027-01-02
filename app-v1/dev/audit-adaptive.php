<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/TimetableBuilder.php';
require dirname(__DIR__).'/src/ChainedTimetable.php';
require dirname(__DIR__).'/src/AdaptiveTimetable.php';
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if ($argc<2) { fwrite(STDERR,"Usage: php audit-adaptive.php file.json [...]\n"); exit(2); }
$failed=false;
foreach (array_slice($argv,1) as $file) {
    try {
        $data=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
        $display=(new \Vozaky\TimetableBuilder())->build($data,true)['display'];
        $adaptive=(new \Vozaky\AdaptiveTimetable())->build($display);
        $expected=[];$actual=[];$slots=0;$occupied=0;$sizes=[];$details=[];
        foreach ($display['columns'] as $column) {
            ksort($column['cells'],SORT_NUMERIC);
            foreach ($column['cells'] as $row=>$cell) $expected[]=[$display['rows'][$row]['name'],$cell];
        }
        foreach ($adaptive['blocks'] as $block) {
            $sizes[]=count($block['columns']);
            $info=['rows'=>count($block['names']),'columns'=>[]];
            foreach ($block['columns'] as $col) {
                $keys=array_keys($col['cells']);
                $info['columns'][]=['ordinal'=>$col['ordinal'],'lines'=>$col['lines'],'trip_ids'=>$col['trip_ids'],'direction'=>$col['direction'],'first'=>$block['names'][$keys[0]],'last'=>$block['names'][$keys[count($keys)-1]],'stops'=>count($keys),'operations'=>array_column($col['operations'],'type')];
            }
            $details[]=$info;
            $slots+=count($block['names'])*count($block['columns']);
            foreach ($block['columns'] as $column) {
                if ($column['direction']===-1) krsort($column['cells'],SORT_NUMERIC);
                else ksort($column['cells'],SORT_NUMERIC);
                foreach ($column['cells'] as $row=>$cell) $actual[]=[$block['names'][$row],$cell];
                $occupied+=count($column['cells']);
            }
        }
        $originalSlots=count($display['rows'])*count($display['columns']);
        $ok=$expected===$actual;
        $failed=$failed||!$ok;
        echo json_encode(['file'=>basename($file),'lossless'=>$ok,'blocks'=>count($sizes),'columns_per_block'=>$sizes,'block_details'=>$details,'original_slots'=>$originalSlots,'adaptive_slots'=>$slots,'occupied'=>$occupied,'original_empty_pct'=>$originalSlots?round(100*(1-$occupied/$originalSlots),2):null,'adaptive_empty_pct'=>$slots?round(100*(1-$occupied/$slots),2):null],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
    } catch (Throwable $e) {
        $failed=true;
        fwrite(STDERR,basename($file).': '.$e->getMessage()."\n");
    }
}
exit($failed?1:0);
