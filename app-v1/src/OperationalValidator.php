<?php
declare(strict_types=1);
namespace Vozaky;

final class OperationalValidator
{
    public function validate(string $json): array
    {
        $result = (new CirculationValidator())->validate($json);
        if (!$result['valid']) { return $result; }
        $data = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        $errors = [];
        $add = static function(string $code, string $path, string $message) use (&$errors): void {
            if (count($errors)>=100) return;
            $errors[] = compact('code', 'path', 'message');
        };
        $active = null;
        $opened = '';
        $types = ['departure', 'return', 'transfer'];
        foreach ($data->trips as $i => $trip) {
            foreach ($trip->stops as $j => $stop) {
                $p = "/trips/$i/stops/$j/events";
                $events = $stop->events ?? [];
                // Explicit internal points are not passenger or documented manipulation stops.
                if (preg_match('/^\s*(?:depo|vrata)(?:\s|$)/iu', $stop->name)) {
                    $add('internal_stop', "/trips/$i/stops/$j/name", 'Vrata a depo nepatří do zastávkových dat.');
                }
                $incoming = $active;
                foreach ($types as $type) {
                    if (!in_array($type.'_end', $events, true)) { continue; }
                    if ($active !== $type) {
                        $add('operation_unmatched_end', $p, "Ukončení bez odpovídajícího začátku: $type.");
                    } else { $active = null; }
                    if ($type === 'return' && ($i !== count($data->trips)-1 || $j !== count($trip->stops)-1)) {
                        $add('return_not_final', $p, 'Zátah musí končit poslední zastávkou oběhu.');
                    }
                }
                foreach ($types as $type) {
                    if (!in_array($type.'_start', $events, true)) { continue; }
                    if ($active !== null) {
                        $add('operation_overlap', $p, "Překryv provozních úseků: $active a $type.");
                    } else { $active = $type; $opened = $p; }
                }
                $first = $i === 0 && $j === 0;
                $last = $i === count($data->trips)-1 && $j === count($trip->stops)-1;
                if (property_exists($stop,'depot') && !(($first && in_array('departure_start',$events,true)) || ($last && in_array('return_end',$events,true)))) {
                    $add('technical_boundary', "/trips/$i/stops/$j/depot", 'Depo pouze na krajní zastávce výjezdu nebo zátahu.');
                }
                if (!isset($stop->time) && $incoming === null && $active === null) {
                    $add('missing_time', "/trips/$i/stops/$j/time", 'Pravidelná jízda vyžaduje čas.');
                }
                if (in_array('chain', $events, true)) {
                    $next = $data->trips[$i+1] ?? null;
                    if ($j !== count($trip->stops)-1 || $next === null || $next->line == $trip->line) {
                        $add('chain_boundary', $p, 'Řetězení musí být na konci spoje před spojem jiné linky.');
                    } else {
                        $nextEvents = $next->stops[0]->events ?? [];
                        if ($active === 'transfer' || $incoming === 'transfer' ||
                            in_array('transfer_start', $nextEvents, true) ||
                            in_array('transfer_end', $nextEvents, true)) {
                            $add('chain_transfer', $p, 'Řetězení nelze kombinovat s manipulačním přejezdem na hranici spojů.');
                        }
                    }
                }
            }
        }
        if ($active !== null) {
            $add('operation_unclosed', $opened, "Neuzavřený provozní úsek: $active.");
        }
        return $errors ? ['valid'=>false,'errors'=>$errors,'identity'=>null] : $result;
    }
}
