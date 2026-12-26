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
    private const EVENTS = [
        'duty_start'=>'Nástup','duty_end'=>'Odstup','break_start'=>'Začátek BP','break_end'=>'Konec BP',
        'departure_start'=>'Výjezd','departure_end'=>'Konec výjezdu',
        'return_start'=>'Zátah','return_end'=>'Konec zátahu',
        'transfer_start'=>'Přejezd','transfer_end'=>'Konec přejezdu','chain'=>'Změna linky',
    ];
    private const OPERATIONS = ['departure'=>'Výjezd','return'=>'Zátah','transfer'=>'Přejezd'];
    private const PERSONAL = ['personal'=>'Osobní výkon','break'=>'BP','outside'=>'Mimo osobní výkon'];

    private function part(array $p):string
    {
        $html='<div class="timetable-part"><span class="timetable-times">';
        if(isset($p['arrival']))$html.=$this->time($p,$p['arrival'],'Příjezd','incoming',true);
        $html.=$this->time($p,$p['time'],'Odjezd','outgoing',false).'</span>';
        $events=[];
        foreach($p['events']??[] as $event){
            if(isset(self::EVENTS[$event]))$events[]=self::e(self::EVENTS[$event]);
        }
        if($events)$html.='<span class="timetable-events">'.implode(' · ',$events).'</span>';
        if(isset($p['dwell_minutes'])&&$p['dwell_minutes']>0)$html.='<span class="timetable-dwell">Pobyt '.(int)$p['dwell_minutes'].' min</span>';
        if(isset($p['note']))$html.='<span class="timetable-note">'.self::e($p['note']).'</span>';
        return $html.'</div>';
    }

    private function time(array $p,string $time,string $label,string $direction,bool $arrival):string
    {
        $classes=['timetable-clock'];
        if($arrival)$classes[]='timetable-arrival';
        $description=[$label.' '.self::clock($time)];
        $personal=$p[$direction.'_personal']??null;
        $operation=$p[$direction.'_operation']??null;
        if(isset(self::PERSONAL[$personal??''])){
            $classes[]='state-'.$personal;
            $description[]=self::PERSONAL[$personal];
        }
        if(isset(self::OPERATIONS[$operation??''])){
            $classes[]='operation-'.$operation;
            $description[]=self::OPERATIONS[$operation];
        }
        return '<span class="'.implode(' ',$classes).'" aria-label="'.self::e(implode(', ',$description)).'" title="'.self::e(implode(', ',$description)).'">'.self::e(self::clock($time)).'</span>';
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
                    $html.=$this->part($p);
                }
                $html.='</td>';
            }
            $html.='</tr>';
        }
        return $html.'</tbody></table></div>';
    }
}
