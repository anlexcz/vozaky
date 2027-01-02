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
            if ($mapping===null) {
                $blocks[]=['names'=>$names,'columns'=>[]];
                $last=count($blocks)-1;
                $mapping=range(0,count($names)-1);
            }
            $mapped=[];
            foreach (array_values($cells) as $i=>$cell) $mapped[$mapping[$i]]=$cell;
            $column['cells']=$mapped;
            $column['direction']=$direction;
            $blocks[$last]['columns'][]=$column;
        }
        return ['blocks'=>$blocks,'boundaries'=>$display['boundaries']];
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
