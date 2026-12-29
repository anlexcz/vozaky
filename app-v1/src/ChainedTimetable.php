<?php
declare(strict_types=1);
namespace Vozaky;

/** Presentation grouping only; original occurrences remain independently addressable. */
final class ChainedTimetable
{
    public function build(array $data, TimetableBuilder $builder, bool $showPersonal=false): array
    {
        $groups = [];
        $previousChain = false;
        $previous = null;
        $boundaries = [];
        $operation = null;
        $duty = false;
        $break = false;
        $types = ['departure','return','transfer'];
        foreach ($data['trips'] as $trip) {
            if (!$previousChain) $groups[] = ['id'=>$trip['id'],'trip_ids'=>[],'lines'=>[],'stops'=>[],'parts'=>[]];
            $g = &$groups[count($groups)-1];
            $g['trip_ids'][] = $trip['id'];
            $g['lines'][] = $trip['line'];
            foreach ($trip['stops'] as $j=>$stop) {
                $part = array_intersect_key($stop,array_flip(['time','arrival','events','note','km','loop','depot']));
                $part['trip_id']=$trip['id'];
                $part['line']=$trip['line'];
                $part['stop_index']=$j;
                $events=$stop['events']??[];
                $part['incoming_operation']=$previous===null && $j===0 ? null : $operation;
                foreach($types as $type){
                    if(in_array($type.'_end',$events,true)) $operation=null;
                }
                foreach($types as $type){
                    if(in_array($type.'_start',$events,true)) $operation=$type;
                }
                $part['outgoing_operation']=$operation;
                if($showPersonal){
                    $part['incoming_personal']=$previous===null && $j===0 ? null : self::personalState($duty,$break);
                    if(in_array('duty_end',$events,true)) $duty=false;
                    if(in_array('break_start',$events,true)) $break=true;
                    if(in_array('break_end',$events,true)) $break=false;
                    if(in_array('duty_start',$events,true)) $duty=true;
                    $part['outgoing_personal']=self::personalState($duty,$break);
                }
                if(isset($stop['arrival'],$stop['time'])) $part['dwell_minutes']=self::minutes($stop['time'])-self::minutes($stop['arrival']);
                if($j===0 && $previous!==null){
                    $boundary=[
                        'from_trip_id'=>$previous['trip_id'],
                        'to_trip_id'=>$trip['id'],
                        'from_stop'=>$previous['stop']['name'],
                        'to_stop'=>$stop['name'],
                        'from_time'=>$previous['stop']['time']??null,
                        'to_time'=>$stop['arrival']??$stop['time']??null,
                        'interval_minutes'=>isset($previous['stop']['time']) && isset($stop['arrival']) || isset($previous['stop']['time'],$stop['time']) ? self::minutes($stop['arrival']??$stop['time'])-self::minutes($previous['stop']['time']) : null,
                        'same_name'=>$previous['stop']['name']===$stop['name'],
                        'chain'=>$previousChain,
                        'operation'=>$part['incoming_operation'],
                    ];
                    // Distance belongs to the destination occurrence, not this annotation.
                    // Do not infer a loop or stationary dwell from a name match.
                    if($showPersonal) $boundary['personal']=$part['incoming_personal'];
                    $boundaries[]=$boundary;
                }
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
            $previous=['trip_id'=>$trip['id'],'stop'=>$lastStop];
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
        return ['rows'=>$layout['rows'],'columns'=>$columns,'boundaries'=>$boundaries];
    }

    private static function personalState(bool $duty,bool $break): string
    {
        return $break ? 'break' : ($duty ? 'personal' : 'outside');
    }

    private static function minutes(string $time): int
    {
        [$h,$m]=explode(':',$time);
        return (int)$h*60+(int)$m;
    }
}
