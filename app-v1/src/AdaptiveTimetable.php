<?php
declare(strict_types=1);
namespace Vozaky;

/** Experimental layout of already role-projected chained columns. Not wired to the viewer. */
final class AdaptiveTimetable
{
    public function build(array $display): array
    {
        $blocks=[];
        foreach ($display['columns'] as $column) {
            $cells=$column['cells'];
            // Existing chained layout has increasing row positions in travel order.
            ksort($cells,SORT_NUMERIC);
            $names=[];
            foreach ($cells as $row=>$cell) $names[]=$display['rows'][$row]['name'];
            if (!$names) continue;
            $last=count($blocks)-1;
            $direction=1;
            $mapping=null;
            if ($last>=0) {
                $reference=$blocks[$last]['names'];
                $forward=self::match($reference,$names);
                $reverse=self::match($reference,array_reverse($names));
                // Conservative first prototype: only unambiguous full subsequences.
                if ($forward!==null && $reverse===null) $mapping=$forward;
                elseif ($reverse!==null && $forward===null) {
                    $mapping=array_reverse($reverse);
                    $direction=-1;
                }
            }
            if ($mapping===null && $last>=0) {
                $reference=$blocks[$last]['names'];
                $f=self::merge($reference,$names);
                $r=self::merge($reference,array_reverse($names));
                // Technical trips follow the same route compatibility rules.
                // Their exclusive rows can be collapsed by the presentation layer.
                if (($f!==null) !== ($r!==null)) {
                    $merged=$f??$r;
                    $direction=$f!==null ? 1 : -1;
                    $mapping=$direction===1 ? $merged['new'] : array_reverse($merged['new']);
                    foreach ($blocks[$last]['columns'] as &$existing) {
                        $remapped=[];
                        foreach ($existing['cells'] as $i=>$cell) $remapped[$merged['old'][$i]]=$cell;
                        $existing['cells']=$remapped;
                        foreach ($existing['operations'] as &$operation) {
                            $operation['rows']=array_map(static fn($i)=>$merged['old'][$i],$operation['rows']);
                            $operation['from']['row']=$merged['old'][$operation['from']['row']];
                            $operation['to']['row']=$merged['old'][$operation['to']['row']];
                        }
                        unset($operation);
                        if (isset($existing['personal_edges'])) {
                            foreach ($existing['personal_edges'] as &$edge) {
                                $edge['from']['row']=$merged['old'][$edge['from']['row']];
                                $edge['to']['row']=$merged['old'][$edge['to']['row']];
                            }
                            unset($edge);
                        }
                    }
                    unset($existing);
                    $blocks[$last]['names']=$merged['names'];
                }
            }
            if ($mapping===null) {
                $blocks[]=['names'=>$names,'columns'=>[]];
                $last=count($blocks)-1;
                $mapping=range(0,count($names)-1);
            }
            $mapped=[];
            foreach (array_values($cells) as $i=>$cell) $mapped[$mapping[$i]]=$cell;
            $column['cells']=$mapped;
            $column['direction']=$direction;
            $column['operations']=self::operations(array_values($cells),$mapping);
            $personal=self::personalEdges(array_values($cells),$mapping);
            if ($personal!==null) $column['personal_edges']=$personal;
            $blocks[$last]['columns'][]=$column;
        }
        // Resolve boundaries only after all row expansions have finished.
        $endpoints=[];
        $ordinal=0;
        foreach ($blocks as $bi=>&$block) {
            foreach ($block['columns'] as $ci=>&$column) {
                $column['ordinal']=$ordinal++;
                // Classify absent rows without inventing a physical passage.
                $positions=array_keys($column['cells']);
                $first=min($positions);
                $last=max($positions);
                $column['row_states']=[];
                foreach ($block['names'] as $row=>$name) {
                    if (!isset($column['cells'][$row])) {
                        $column['row_states'][$row]=($row<$first || $row>$last) ? 'outside' : 'unlisted';
                        continue;
                    }
                    $timed=false;
                    foreach ($column['cells'][$row]['parts'] as $part) {
                        if (($part['time']??null)!==null || ($part['arrival']??null)!==null) {
                            $timed=true;
                            break;
                        }
                    }
                    $column['row_states'][$row]=$timed ? 'timed' : 'untimed';
                }
                $cells=$column['cells'];
                if ($column['direction']===-1) krsort($cells,SORT_NUMERIC);
                else ksort($cells,SORT_NUMERIC);
                foreach ($cells as $row=>$cell) {
                    foreach ($cell['parts'] as $part) {
                        $id=$part['trip_id'];
                        $point=['block'=>$bi,'column'=>$ci,'row'=>$row,'stop_index'=>$part['stop_index']];
                        if (!isset($endpoints[$id]['first'])) $endpoints[$id]['first']=$point;
                        $endpoints[$id]['last']=$point;
                    }
                }
            }
            unset($column);
            // Only rows exclusively occupied by operation interiors may collapse.
            // Keep operation endpoints and any regular occurrence visible.
            $exclusive=[];
            foreach ($block['names'] as $row=>$name) {
                $occupied=false;
                $safe=true;
                foreach ($block['columns'] as $column) {
                    if (!isset($column['cells'][$row])) continue;
                    $occupied=true;
                    $interior=false;
                    foreach ($column['operations'] as $operation) {
                        if (in_array($row,$operation['rows'],true)
                            && $row!==$operation['from']['row']
                            && $row!==$operation['to']['row']) $interior=true;
                    }
                    foreach ($column['cells'][$row]['parts'] as $part) {
                        if (!in_array($part['incoming_operation']??null,['departure','return','transfer'],true)
                            || ($part['incoming_operation']??null)!==($part['outgoing_operation']??null)
                            || !empty($part['events']) || !empty($part['note'])) $interior=false;
                    }
                    if (!$interior) {$safe=false;break;}
                }
                if ($occupied && $safe) $exclusive[]=$row;
            }
            $block['collapsible_ranges']=[];
            foreach ($exclusive as $row) {
                $last=count($block['collapsible_ranges'])-1;
                if ($last>=0 && $block['collapsible_ranges'][$last]['end']===$row-1) {
                    $block['collapsible_ranges'][$last]['end']=$row;
                } else {
                    $block['collapsible_ranges'][]=['start'=>$row,'end'=>$row];
                }
            }
        }
        unset($block);
        $boundaries=$display['boundaries'];
        foreach ($boundaries as &$boundary) {
            $boundary['from_position']=$endpoints[$boundary['from_trip_id']]['last']??null;
            $boundary['to_position']=$endpoints[$boundary['to_trip_id']]['first']??null;
        }
        unset($boundary);
        return ['blocks'=>$blocks,'boundaries'=>$boundaries];
    }

    /**
     * Merge unique-name routes with consistent common-stop order.
     * Require substantial overlap and reject competing interior branches.
     * Unequal repeated names remain separate, anchored by common stops.
     */
    private static function merge(array $a,array $b): ?array
    {
        $originalA=$a;
        $originalB=$b;
        $countsA=array_count_values($a);
        $countsB=array_count_values($b);
        // Unequal repeated occurrences are kept as distinct rows, not guessed.
        // Match only unique anchors for such names.
        $unequal=[];
        foreach ($countsA+$countsB as $name=>$count) {
            $ca=$countsA[$name]??0;
            $cb=$countsB[$name]??0;
            if (max($ca,$cb)>1 && $ca!==$cb) $unequal[$name]=true;
        }
        // Occurrence keys are collision-free even for names containing separators.
        $a=self::occurrenceKeys($a);
        $b=self::occurrenceKeys($b);
        foreach ($originalA as $i=>$name) if (isset($unequal[$name])) $a[$i]='A:'.$i;
        foreach ($originalB as $i=>$name) if (isset($unequal[$name])) $b[$i]='B:'.$i;
        $common=array_values(array_intersect($a,$b));
        if (count($common)<3 || count($common)*5<4*min(count($a),count($b))) return null;
        if ($common!==array_values(array_intersect($b,$a))) return null;
        $names=[];$old=[];$new=[];$i=0;$j=0;
        foreach ($common as $anchor) {
            $ai=array_search($anchor,$a,true);
            $bj=array_search($anchor,$b,true);
            if ($ai>$i && $bj>$j) {
                // Only permit a competing gap if both sides contain the same
                // ambiguous repeated stop. Keep the two paths separate.
                $shared=array_intersect(array_slice($originalA,$i,$ai-$i),array_slice($originalB,$j,$bj-$j));
                if (!array_filter($shared,static fn($name)=>isset($unequal[$name]))) return null;
            }
            while ($i<$ai) {$old[$i]=count($names);$names[]=$originalA[$i++];}
            while ($j<$bj) {$new[$j]=count($names);$names[]=$originalB[$j++];}
            $names[]=$originalA[$i];$old[$i++]=count($names)-1;$new[$j++]=count($names)-1;
        }
        if ($i<count($a) && $j<count($b)) return null;
        while ($i<count($a)) {$old[$i]=count($names);$names[]=$originalA[$i++];}
        while ($j<count($b)) {$new[$j]=count($names);$names[]=$originalB[$j++];}
        return ['names'=>$names,'old'=>$old,'new'=>$new];
    }

    /**
     * Describe contiguous explicitly marked operation edges in travel order.
     * Keep all cells and parts; collapse is a presentation choice only.
     */
    private static function operations(array $cells,array $mapping): array
    {
        $segments=[];
        $active=null;
        $previous=null;
        foreach ($cells as $i=>$cell) {
            foreach ($cell['parts'] as $part) {
                $type=$part['incoming_operation']??null;
                $current=['row'=>$mapping[$i],'trip_id'=>$part['trip_id'],'stop_index'=>$part['stop_index']];
                if ($previous!==null && in_array($type,['departure','return','transfer'],true)) {
                    if ($active===null || $segments[$active]['type']!==$type) {
                        $segments[]=['type'=>$type,'from'=>$previous,'to'=>$current,'rows'=>[$previous['row']]];
                        $active=count($segments)-1;
                    }
                    $segments[$active]['to']=$current;
                    if (end($segments[$active]['rows'])!==$current['row']) $segments[$active]['rows'][]=$current['row'];
                } else {
                    $active=null;
                }
                $previous=$current;
            }
        }
        return $segments;
    }

    /** Personal state belongs to a directed edge, never to the visual row order. */
    private static function personalEdges(array $cells,array $mapping): ?array
    {
        $edges=[];
        $previous=null;
        $authorized=false;
        foreach ($cells as $i=>$cell) {
            foreach ($cell['parts'] as $part) {
                $current=['row'=>$mapping[$i],'trip_id'=>$part['trip_id'],'stop_index'=>$part['stop_index']];
                if (array_key_exists('incoming_personal',$part)) {
                    $authorized=true;
                    $state=$part['incoming_personal'];
                    if ($previous!==null && in_array($state,['personal','break','outside'],true)) {
                        $edges[]=['from'=>$previous,'to'=>$current,'state'=>$state];
                    }
                }
                $previous=$current;
            }
        }
        return $authorized ? $edges : null;
    }

    private static function occurrenceKeys(array $names): array
    {
        $seen=[];$keys=[];
        foreach ($names as $name) {
            $seen[$name]=($seen[$name]??0)+1;
            $keys[]=strlen($name).':'.$name.':'.$seen[$name];
        }
        return $keys;
    }

    /** Reject ambiguous occurrence matches instead of guessing. */
    private static function match(array $reference,array $names): ?array
    {
        $first=[];
        $cursor=0;
        foreach ($names as $name) {
            while ($cursor<count($reference) && $reference[$cursor]!==$name) ++$cursor;
            if ($cursor===count($reference)) return null;
            $first[]=$cursor++;
        }
        $last=[];
        $cursor=count($reference)-1;
        foreach (array_reverse($names) as $name) {
            while ($cursor>=0 && $reference[$cursor]!==$name) --$cursor;
            if ($cursor<0) return null;
            $last[]=$cursor--;
        }
        return $first===array_reverse($last) ? $first : null;
    }
}
