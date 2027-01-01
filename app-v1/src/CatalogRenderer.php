<?php
declare(strict_types=1);
namespace Vozaky;

final class CatalogRenderer
{
    public function render(AuthorizedCirculations $service, array $query, bool $dayView = false): string
    {
        $e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $filters = [];
        foreach (['date','line','order'] as $key) {
            $v = $query[$key] ?? '';
            if (!is_string($v)) throw new \InvalidArgumentException('Invalid filter');
            if ($v !== '' && $key !== 'date' && (!preg_match('/^[1-9][0-9]{0,9}$/D',$v) || (int)$v > 2147483647)) throw new \InvalidArgumentException('Invalid filter');
            $filters[$key] = $v;
        }
        $r = $service->catalog($filters['date'] ?: null,$filters['line'] === '' ? null : (int)$filters['line'],$filters['order'] === '' ? null : (int)$filters['order']);
        $active = count(array_filter($filters, static fn(string $value): bool => $value !== ''));
        $html = '<div class="viewer-catalog layout-list">'.($dayView ? '<a class="catalog-back" href="/">← Zpět na katalog</a><h1>'.$e(date('j. n. Y',strtotime($filters['date']))).'</h1>' : '<h1>Přehled vozáků</h1>').'<details class="catalog-filter-panel"><summary>Filtry'.($active ? ' ('.$active.' aktivní)' : '').'</summary><form class="viewer-filters" method="get" action="/"><label>Datum <input type="date" name="date" value="'.$e($filters['date']).'"></label><label>Linka <input type="number" min="1" max="2147483647" name="line" value="'.$e($filters['line']).'"></label><label>Pořadí <input type="number" min="1" max="2147483647" name="order" value="'.$e($filters['order']).'"></label><div class="viewer-filter-actions"><button class="control-primary">Filtrovat</button><a href="/">Zrušit filtry</a></div></form></details>';
        if (!$r['entries']) {
            $filtered = $filters['date'] !== '' || $filters['line'] !== '' || $filters['order'] !== '';
            return $html.'<div class="catalog-empty"><p>'.($filtered ? 'Zadaným filtrům neodpovídají žádné dostupné vozáky.' : 'Žádné dostupné vozáky.').'</p>'.($filtered ? '<a href="/">Zobrazit všechny dostupné vozáky</a>' : '').'</div></div>';
        }
        $day = null;
        $month = null;
        $months = [1=>'Leden','Únor','Březen','Duben','Květen','Červen','Červenec','Srpen','Září','Říjen','Listopad','Prosinec'];
        $weekdays = [1=>'Po','Út','St','Čt','Pá','So','Ne'];
        foreach ($r['entries'] as $entry) {
            $nextMonth = substr($entry['date'],0,7);
            if ($month !== $nextMonth) {
                if ($day !== null) $html .= '</ul></section>';
                if ($month !== null) $html .= '</details>';
                $month = $nextMonth;
                $day = null;
                $stamp = strtotime($entry['date']);
                $html .= '<details class="catalog-month" open><summary>'.$e($months[(int)date('n',$stamp)].' '.date('Y',$stamp)).'</summary>';
            }
            if ($day !== $entry['date']) {
                if ($day !== null) $html .= '</ul></section>';
                $day = $entry['date'];
                $stamp = strtotime($day);
                $html .= '<section class="catalog-day"><h2><a href="/'.$e($day).'"><span>'.$e(date('j. n. Y',$stamp)).'</span> <small>'.$e($weekdays[(int)date('N',$stamp)]).'</small></a></h2><ul>';
            }
            $html .= '<li><a href="/'.$e($entry['date']).'/'.$e((string)$entry['line']).'-'.$e((string)$entry['order']).'"><strong>'.$e(implode('+',$entry['lines'])).' / '.$e((string)$entry['order']).'</strong><span aria-hidden="true">›</span></a></li>';
        }
        return $html.'</ul></section></details></div>';
    }
}
