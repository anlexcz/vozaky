<?php
declare(strict_types=1);
namespace Vozaky;

/** Presentation grouping only; original occurrences remain independently addressable. */
final class ChainedTimetable
{
    public function build(array $data, TimetableBuilder $builder): array
    {
        $groups = [];
        $previousChain = false;
        foreach ($data['trips'] as $trip) {
            if (!$previousChain) $groups[] = ['id'=>$trip['id'],'trip_ids'=>[],'lines'=>[],'stops'=>[],'parts'=>[]];
            $g = &$groups[count($groups)-1];
            $g['trip_ids'][] = $trip['id'];
            $g['lines'][] = $trip['line'];
            foreach ($trip['stops'] as $j=>$stop) {
                $part = array_intersect_key($stop,array_flip(['time','arrival','events','note','km']));
                $part['trip_id']=$trip['id'];
                $part['line']=$trip['line'];
                $part['stop_index']=$j;
                $last=count($g['stops'])-1;
                // Only an explicitly chained boundary may share a visual cell.
                if ($previousChain && $j===0 && $last>=0 && $g['stops'][$last]['name']===$stop['name']) {
                    $g['parts'][$last][]=$part;
                } else {
                    $g['stops'][]=['name'=>$stop['name']];
                    $g['parts'][]=[$part];
                }
            }
            $lastStop=$trip['stops'][count($trip['stops'])-1];
            $previousChain=in_array('chain',$lastStop['events']??[],true);
            unset($g);
        }
        $layout=$builder->buildRows(['trips'=>$groups]);
        $columns=[];
        foreach($groups as $g){
            $cells=[];
            foreach($g['parts'] as $j=>$parts){
                $row=$layout['trip_rows'][$g['id']][$j];
                $cells[$row]=['parts'=>$parts,'first'=>$j===0,'last'=>$j===count($g['parts'])-1];
            }
            $columns[]=['trip_ids'=>$g['trip_ids'],'lines'=>$g['lines'],'cells'=>$cells];
        }
        return ['rows'=>$layout['rows'],'columns'=>$columns];
    }
}
