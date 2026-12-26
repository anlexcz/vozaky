<?php
declare(strict_types=1);
namespace Vozaky;

/** Renders only the already authorized display model. */
final class TimetableRenderer
{
    private static function e(string $s):string
    {
        return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    }
    private static function clock(string $s):string
    {
        [$h,$m]=explode(':',$s);
        return sprintf('%02d:%s',(int)$h%24,$m);
    }
    public function render(array $model):string
    {
        $d=$model['display'];
        $html='<div class="timetable-scroll" tabindex="0" role="region" aria-label="Vozový jízdní řád"><table class="timetable"><caption>Vozový jízdní řád</caption><thead><tr><th scope="col">Zastávka</th>';
        foreach($d['columns'] as $c){
            $html.='<th scope="col">'.self::e(implode(' → ',$c['lines'])).'</th>';
        }
        $html.='</tr></thead><tbody>';
        foreach($d['rows'] as $i=>$row){
            $html.='<tr><th scope="row">'.self::e($row['name']).'</th>';
            foreach($d['columns'] as $c){
                $cell=$c['cells'][$i]??null;
                if($cell===null){$html.='<td class="timetable-empty"></td>';continue;}
                $html.='<td'.($cell['first']||$cell['last']?' class="timetable-terminal"':'').'>';
                foreach($cell['parts'] as $p){
                    $html.='<div class="timetable-part"><span class="timetable-times">';
                    if(isset($p['arrival']))$html.='<span class="timetable-arrival" aria-label="Příjezd '.self::e(self::clock($p['arrival'])).'">'.self::e(self::clock($p['arrival'])).'</span>';
                    $html.='<span aria-label="Odjezd '.self::e(self::clock($p['time'])).'">'.self::e(self::clock($p['time'])).'</span></span></div>';
                }
                $html.='</td>';
            }
            $html.='</tr>';
        }
        return $html.'</tbody></table></div>';
    }
}
