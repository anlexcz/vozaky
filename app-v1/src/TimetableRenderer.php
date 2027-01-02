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

    private function part(array $p,bool $showMileage):string
    {
        $classes=['timetable-part'];
        $incoming=$p['incoming_personal']??null;
        $outgoing=$p['outgoing_personal']??null;
        $states=[];
        if(isset($p['arrival']))$states[]=$incoming;
        if(isset($p['time']))$states[]=$outgoing;
        if(!$states)$states=[$incoming,$outgoing];
        $unique=array_unique($states,SORT_REGULAR);
        if(count($unique)===1 && in_array($unique[0],['personal','break'],true))$classes[]='part-state-'.$unique[0];
        if(array_intersect($p['events']??[],['duty_start','duty_end','break_start','break_end']))$classes[]='part-duty-boundary';
        $html='<div class="'.implode(' ',$classes).'"><span class="timetable-times">';
        if(isset($p['arrival']))$html.=$this->time($p,$p['arrival'],'Příjezd','incoming',true);
        if(isset($p['time']))$html.=$this->time($p,$p['time'],'Odjezd','outgoing',false);
        if(!isset($p['time']) && !isset($p['arrival']))$html.='<span class="timetable-clock" aria-label="Čas není znám">—</span>';
        $html.='</span>';
        $events=[];
        foreach($p['events']??[] as $event){
            if(isset(self::EVENTS[$event]))$events[]=self::e(self::EVENTS[$event]);
        }
        if($events)$html.='<span class="timetable-events">'.implode(' · ',$events).'</span>';
        if(isset($p['dwell_minutes'])&&$p['dwell_minutes']>0)$html.='<details class="timetable-extra"><summary aria-label="Zobrazit délku pobytu" title="Pobyt">◷</summary><span class="timetable-dwell">Pobyt '.(int)$p['dwell_minutes'].' min</span></details>';
        if(isset($p['note'])&&$p['note']!=='')$html.='<details class="timetable-extra"><summary aria-label="Zobrazit poznámku" title="Poznámka">ⓘ</summary><span class="timetable-note">'.self::e($p['note']).'</span></details>';
        if($showMileage && array_key_exists('km',$p))$html.='<span class="timetable-km" title="Vzdálenost od předchozího bodu">'.($p['km']===null?'? km':self::km($p['km'])).'</span>';
        foreach(['loop'=>'Smyčka','depot'=>'Depo'] as $field=>$label)
            if($showMileage && array_key_exists($field,$p))$html.='<span class="timetable-km">'.self::e($label).': '.($p[$field]===null?'? km':self::km($p[$field])).'</span>';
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

    private static function km(int|float $km):string
    {
        return number_format($km,3,',',' ').' km';
    }

    private static function summary(array $s):string
    {
        return self::km($s['known_km']).($s['complete']?'':' + ? (neznámé úseky: '.(int)$s['unknown_segments'].')');
    }

    private function mileage(array $m):string
    {
        $html='<section class="mileage-summary" aria-label="Kilometrické souhrny"><h2>Kilometry</h2><dl class="mileage-totals">';
        foreach(['total'=>'Celý oběh','personal'=>'Osobní výkon','break'=>'Během BP'] as $key=>$label){
            $html.='<div><dt>'.$label.'</dt><dd>'.self::summary($m[$key]).'</dd></div>';
        }
        $html.='</dl><details><summary>Rozpad podle linek a skupin</summary><table class="mileage-breakdown"><thead><tr><th scope="col">Linka / skupina</th><th scope="col">Celkem</th><th scope="col">Osobní</th><th scope="col">BP</th></tr></thead><tbody>';
        foreach($m['lines'] as $line=>$b)$html.=$this->mileageRow('Linka '.$line,$b);
        foreach($m['groups'] as $i=>$b)$html.=$this->mileageRow('Skupina '.($i+1).' ('.implode(' + ',$b['lines']).')',$b);
        return $html.'</tbody></table></details></section>';
    }

    private function mileageRow(string $label,array $b):string
    {
        $html='<tr><th scope="row">'.self::e($label).'</th>';
        foreach(['total','personal','break'] as $key)$html.='<td>'.self::summary($b[$key]).'</td>';
        return $html.'</tr>';
    }

    public function renderDayMileage(array $m):string
    {
        $html='<section class="mileage-summary" aria-label="Kilometry za provozní den"><h2>Kilometry za celý provozní den</h2><p>Uložené oběhy: '.(int)$m['circulation_count'].' · Bez ohledu na filtr.</p><dl class="mileage-totals">';
        foreach(['total'=>'Celkem','personal'=>'Osobní výkon','break'=>'Během BP'] as $key=>$label)
            $html.='<div><dt>'.$label.'</dt><dd>'.self::summary($m[$key]).'</dd></div>';
        $html.='</dl><details><summary>Rozpad podle linek</summary><table class="mileage-breakdown"><thead><tr><th scope="col">Linka</th><th scope="col">Celkem</th><th scope="col">Osobní</th><th scope="col">BP</th></tr></thead><tbody>';
        foreach($m['lines'] as $line=>$b)$html.=$this->mileageRow('Linka '.$line,$b);
        return $html.'</tbody></table></details></section>';
    }

    /** Scope links are supplied only by the authorized detail controller. */
    public function renderScope(string $active):string
    {
        $html='<nav class="timetable-scope" aria-label="Rozsah jízdního řádu">';
        foreach (['personal'=>'Osobní výkon','full'=>'Celý oběh'] as $scope=>$label) {
            $html.='<a href="?scope='.$scope.'"'.($active===$scope?' aria-current="true"':'').'>'.$label.'</a>';
        }
        return $html.'</nav>';
    }

    public function render(array $model, bool $adaptive=false):string
    {
        $d=$model['display'];
        $tables=[$d];
        if ($adaptive && isset($model['adaptive'])) {
            $tables=[];
            foreach ($model['adaptive']['blocks'] as $block) {
                $tables[]=['rows'=>array_map(static fn($name)=>['name'=>$name],$block['names']), 'columns'=>$block['columns'],'collapsible_ranges'=>$block['collapsible_ranges']??[]];
            }
        }
        $showMileage=isset($model['mileage']);
        $html='';
        if($showMileage)$html.='<div class="timetable-options"><label><input type="checkbox" class="timetable-mileage-toggle" aria-controls="timetable-region"> Zobrazit kilometry v tabulce</label></div>';
        $html.='<p class="timetable-scroll-hint">Další jízdy zobrazíš posunutím tabulky do strany.</p>';
        foreach ($tables as $index=>$table) {
        $region=$index===0?'timetable-region':'timetable-region-'.($index+1);
        $html.='<div id="'.$region.'" class="timetable-scroll" tabindex="0" role="region" aria-label="Vozový jízdní řád"><table class="timetable"><caption>Vozový jízdní řád</caption><thead><tr><th scope="col">Zastávka</th>';
        $previousLines=null;
        foreach($table['columns'] as $c){
            $operations=[];
            $rows=array_keys($c['cells']);
            foreach($c['cells'] as $cell) foreach($cell['parts'] as $part){
                foreach(['incoming_operation','outgoing_operation'] as $key){
                    $type=$part[$key]??null;
                    if(isset(self::OPERATIONS[$type??'']))$operations[$type]=self::OPERATIONS[$type];
                }
                foreach($part['events']??[] as $event){
                    foreach(self::OPERATIONS as $type=>$label){
                        if($event===$type.'_start'||$event===$type.'_end')$operations[$type]=$label;
                    }
                }
            }
            $direction=count($rows)>1 ? (($c['direction']??($rows[0]<end($rows)?1:-1))===1?'Dolů':'Nahoru') : '';
            $lines=implode(' → ',$c['lines']);
            $html.='<th scope="col" aria-label="'.self::e('Linka '.$lines.($direction!==''?', směr '.$direction:'')).'">';
            if(!$adaptive || $previousLines!==$lines)$html.='<span class="timetable-header-line">'.self::e($lines).'</span>';
            $previousLines=$lines;
            if($direction!=='')$html.='<span class="timetable-header-direction" aria-label="'.self::e($direction).'" title="'.self::e($direction).'">'.($adaptive?($direction==='Dolů'?'↓':'↑'):$direction).'</span>';
            if($operations)$html.='<span class="timetable-header-operation">'.self::e(implode(' · ',$operations)).'</span>';
            $html.='</th>';
        }
        $html.='</tr></thead><tbody>';
        $ranges=[];$rangeRows=[];
        foreach($table['collapsible_ranges']??[] as $range){
            $start=(int)$range['start'];$end=(int)$range['end'];
            $id=$region.'-operation-'.$start;
            $ranges[$start]=['id'=>$id,'count'=>$end-$start+1];
            for($j=$start;$j<=$end;$j++)$rangeRows[$j]=$id;
        }
        foreach($table['rows'] as $i=>$row){
            if(isset($ranges[$i])){
                $range=$ranges[$i];
                $html.='<tr class="timetable-operation-control" hidden><td colspan="'.(count($table['columns'])+1).'"><button type="button" class="timetable-operation-toggle" data-operation-range="'.$range['id'].'" aria-expanded="true">Manipulační úsek ('.$range['count'].' zast.)</button></td></tr>';
            }
            $terminal=false;
            foreach($table['columns'] as $column){
                $candidate=$column['cells'][$i]??null;
                if($candidate!==null && ($candidate['first']||$candidate['last'])){$terminal=true;break;}
            }
            $name=self::e($row['name']);
            $html.='<tr'.(isset($rangeRows[$i])?' data-operation-row="'.$rangeRows[$i].'"':'').'><th scope="row"'.($terminal?' class="timetable-stop-terminal"':'').'><span class="timetable-stop-name" tabindex="0" title="'.$name.'">'.$name.'</span></th>';
            foreach($table['columns'] as $c){
                $cell=$c['cells'][$i]??null;
                if($cell===null){$html.='<td class="timetable-empty"></td>';continue;}
                $html.='<td class="timetable-filled'.($cell['first']||$cell['last']?' timetable-terminal':'').'">';
                foreach($cell['parts'] as $p){
                    $html.=$this->part($p,$showMileage);
                }
                $html.='</td>';
            }
            $html.='</tr>';
        }
        $html.='</tbody>';
        if($showMileage){
            $html.='<tfoot class="timetable-mileage-footer"><tr><th scope="row">Kilometry jízd</th>';
            foreach($table['columns'] as $c){
                $html.='<td>';
                foreach($c['trip_ids'] as $i=>$id){
                    $html.='<div class="timetable-trip-km"><span>Linka '.(int)$c['lines'][$i].'</span><strong>Osobní: '.self::summary($model['mileage']['personal_trips'][$id]).'</strong><small>Celá jízda: '.self::summary($model['mileage']['trips'][$id]).'</small></div>';
                }
                $html.='</td>';
            }
            $html.='</tr></tfoot>';
        }
        $html.='</table></div>';
        }
        if (!empty($d['boundaries'])) {
            $html.='<details class="timetable-boundaries"><summary>Intervaly mezi jízdami</summary><ul>';
            foreach ($d['boundaries'] as $b) {
                $label=self::e($b['from_stop']).($b['same_name']?'':' → '.self::e($b['to_stop']));
                $html.='<li><span>'.$label.'</span><span>'.($b['from_time']===null?'—':self::clock($b['from_time'])).' – '.($b['to_time']===null?'—':self::clock($b['to_time'])).'</span><strong>'.(int)$b['interval_minutes'].' min</strong></li>';
            }
            $html.='</ul><p>Interval mezi jízdami nemusí znamenat stání na místě.</p></details>';
        }
        $personal=false;
        foreach ($d['columns'] as $column) foreach ($column['cells'] as $cell) foreach ($cell['parts'] as $part) {
            if (array_key_exists('outgoing_personal',$part)) $personal=true;
        }
        $html.='<details class="timetable-legend"><summary>Legenda</summary><ul><li>Příjezd šedě před odjezdem; samostatný čas podle dostupných údajů</li><li>◷ – délka pobytu; ⓘ – poznámka (rozbalitelné)</li><li>— – čas není znám</li><li><span class="legend-operation">Šedá</span> – výjezd, zátah, přejezd</li>';
        if ($adaptive) $html.='<li>↓ / ↑ – směr čtení jízdy; číslo linky při změně</li><li>Manipulační úsek – rozbalitelné zastávky technické jízdy</li>';
        if ($personal) $html.='<li><span class="legend-personal">Červený proužek</span> – osobní výkon</li><li><span class="legend-break">Jantarový proužek</span> – BP</li>';
        if ($showMileage) $html.='<li>? km – neznámá vzdálenost</li>';
        $html.='</ul></details>';
        if(isset($model['note']) && $model['note']!=='')$html.='<section class="circulation-note"><h2>Poznámka</h2><p>'.self::e($model['note']).'</p></section>';
        if($showMileage)$html.=$this->mileage($model['mileage']);
        return $html;
    }
}
