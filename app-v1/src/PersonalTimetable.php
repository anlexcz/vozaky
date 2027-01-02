<?php
declare(strict_types=1);
namespace Vozaky;

/** Presentation-only projection; never modifies the authorized full circulation. */
final class PersonalTimetable
{
    public function build(array $display): ?array
    {
        $occurrences=[];
        foreach ($display['columns'] as $ci=>$column) {
            $cells=$column['cells'];
            ksort($cells,SORT_NUMERIC);
            foreach ($cells as $row=>$cell) {
                foreach ($cell['parts'] as $part) {
                    $occurrences[]=['column'=>$ci,'row'=>$row,'part'=>$part];
                }
            }
        }
        $first=null;$last=null;
        foreach ($occurrences as $i=>$entry) {
            $part=$entry['part'];
            if (($part['outgoing_personal']??null)==='personal' && isset($occurrences[$i+1])
                && ($occurrences[$i+1]['part']['incoming_personal']??null)==='personal') {
                $first??=$i;
                $last=$i+1;
            }
        }
        if ($first===null || $last===null) return null;
        $rows=[];$columns=[];$tripIds=[];
        foreach (array_slice($occurrences,$first,$last-$first+1) as $offset=>$entry) {
            $ci=$entry['column'];$row=$entry['row'];$part=$entry['part'];
            // Incoming distance at the first retained occurrence belongs to the omitted approach.
            if ($offset===0) unset($part['km']);
            // Local distances use the outgoing state, except the final return
            // which uses the incoming state (same rule as CirculationSegments).
            if ($offset===$last-$first) {
                $finalReturn=$last===count($occurrences)-1 && in_array('return_end',$part['events']??[],true);
                $state=$finalReturn ? ($part['incoming_personal']??null) : ($part['outgoing_personal']??null);
                if ($state!=='personal') unset($part['loop'],$part['depot']);
            }
            if (!isset($columns[$ci])) $columns[$ci]=['trip_ids'=>[],'lines'=>[],'cells'=>[]];
            $column=&$columns[$ci];
            $id=$part['trip_id'];
            if (!in_array($id,$column['trip_ids'],true)) {
                $column['trip_ids'][]=$id;
                $column['lines'][]=$part['line'];
            }
            $tripIds[$id]=true;
            if (!isset($column['cells'][$row])) $column['cells'][$row]=['parts'=>[],'first'=>false,'last'=>false];
            $column['cells'][$row]['parts'][]=$part;
            $rows[$row]=$display['rows'][$row];
            unset($column);
        }
        foreach ($columns as &$column) {
            $keys=array_keys($column['cells']);
            $column['cells'][$keys[0]]['first']=true;
            $column['cells'][$keys[count($keys)-1]]['last']=true;
        }
        unset($column);
        $boundaries=array_values(array_filter($display['boundaries'],static fn($b)=>isset($tripIds[$b['from_trip_id']],$tripIds[$b['to_trip_id']])));
        return ['rows'=>$rows,'columns'=>array_values($columns),'boundaries'=>$boundaries];
    }
}
