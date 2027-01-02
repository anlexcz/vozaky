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
                if (($f!==null) !== ($r!==null)) {
                    $merged=$f??$r;
                    $direction=$f!==null ? 1 : -1;
                    $mapping=$direction===1 ? $merged['new'] : array_reverse($merged['new']);
                    foreach ($blocks[$last]['columns'] as &$existing) {
                        $remapped=[];
                        foreach ($existing['cells'] as $i=>$cell) $remapped[$merged['old'][$i]]=$cell;
                        $existing['cells']=$remapped;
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
            $blocks[$last]['columns'][]=$column;
        }
        return ['blocks'=>$blocks,'boundaries'=>$display['boundaries']];
    }

    /**
     * Merge unique-name routes with consistent common-stop order.
     * Require substantial overlap and reject competing interior branches.
     * Repeated names are deliberately deferred to occurrence-aware matching.
     */
    private static function merge(array $a,array $b): ?array
    {
        if (count(array_unique($a))!==count($a) || count(array_unique($b))!==count($b)) return null;
        $common=array_values(array_intersect($a,$b));
        if (count($common)<3 || count($common)*5<4*min(count($a),count($b))) return null;
        if ($common!==array_values(array_intersect($b,$a))) return null;
        $names=[];$old=[];$new=[];$i=0;$j=0;
        foreach ($common as $anchor) {
            $ai=array_search($anchor,$a,true);
            $bj=array_search($anchor,$b,true);
            if ($ai>$i && $bj>$j) return null;
            while ($i<$ai) {$old[$i]=count($names);$names[]=$a[$i++];}
            while ($j<$bj) {$new[$j]=count($names);$names[]=$b[$j++];}
            $old[$i++]=count($names);$new[$j++]=count($names);$names[]=$anchor;
        }
        if ($i<count($a) && $j<count($b)) return null;
        while ($i<count($a)) {$old[$i]=count($names);$names[]=$a[$i++];}
        while ($j<count($b)) {$new[$j]=count($names);$names[]=$b[$j++];}
        return ['names'=>$names,'old'=>$old,'new'=>$new];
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
