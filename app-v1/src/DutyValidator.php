<?php
declare(strict_types=1);
namespace Vozaky;

final class DutyValidator
{
    public function validate(string $json): array
    {
        $result = (new OperationalValidator())->validate($json);
        $result['warnings'] = [];
        if (!$result['valid']) { return $result; }
        $data = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        $errors = [];
        $warnings = [];
        $add = static function(string $code, string $path, string $message) use (&$errors): void {
            if (count($errors)>=100) return;
            $errors[] = compact('code', 'path', 'message');
        };
        // Notes are visible to non-admin users; explicit distance quantities belong in km.
        $checkNote = static function(?string $note, string $path) use ($add): void {
            if ($note !== null && preg_match('/(?<![\\p{L}\\p{N}])\\d+(?:[.,]\\d+)?\\s*(?:km|m|kilometr\\p{L}*|metr\\p{L}*)(?![\\p{L}])/iu', $note)) {
                $add('distance_in_note', $path, 'Vzdálenost patří do atributu km, nikoli do poznámky.');
            }
        };
        $checkNote($data->note ?? null, '/note');
        $first = $data->trips[0]->stops[0];
        $lastTrip = $data->trips[count($data->trips)-1];
        $last = $lastTrip->stops[count($lastTrip->stops)-1];
        foreach (['departure'=>[$first,'duty_start'],'return'=>[$last,'duty_end']] as $type=>[$boundary,$event]) {
            $field=$type.'_km';
            $flag=$type.'_personal';
            if (property_exists($data,$flag) && (!property_exists($data,$field) ||
                ($data->$flag && !in_array($event,$boundary->events ?? [],true)))) {
                $add('technical_personal_boundary','/'.$flag,'Osobní technický pohyb vyžaduje vzdálenost a při potvrzení odpovídající hranici výkonu.');
            }
            if (property_exists($data,$field) && $data->$field===null) {
                $warnings[]=['code'=>'unknown_km','path'=>'/'.$field,'message'=>'Neznámá technická vzdálenost.'];
            }
        }
        $duty = false;
        $break = false;
        $dutyPath = '';
        $breakPath = '';
        foreach ($data->trips as $i => $trip) {
            foreach ($trip->stops as $j => $stop) {
                $p = "/trips/$i/stops/$j";
                $checkNote($stop->note ?? null, "$p/note");
                $e = $stop->events ?? [];
                $has = static fn(string $event): bool => in_array($event, $e, true);
                if ($i === 0 && $j === 0 && ($stop->km === null || $stop->km != 0)) {
                    $add('first_km', "$p/km", 'První bod musí mít nulovou vzdálenost.');
                }
                if ($stop->km === null && count($warnings)<100) {
                    $warnings[] = ['code'=>'unknown_km','path'=>"$p/km",'message'=>'Neznámá příchozí vzdálenost.'];
                }
                // Arrival events precede departure events, regardless of array order.
                if ($has('duty_end')) {
                    if (!$duty || $break) {
                        $add('invalid_duty_end', "$p/events", 'Odstup bez aktivního výkonu nebo během BP.');
                    } else { $duty = false; }
                }
                if ($has('break_start')) {
                    if (!$duty || $break) {
                        $add('invalid_break_start', "$p/events", 'BP musí začít uvnitř výkonu bez jiné aktivní BP.');
                    } else { $break = true; $breakPath = "$p/events"; }
                }
                if ($has('break_end')) {
                    if (!$duty || !$break) {
                        $add('invalid_break_end', "$p/events", 'Konec BP bez aktivní BP.');
                    } else { $break = false; }
                }
                if ($has('duty_start')) {
                    if ($duty || $break) {
                        $add('invalid_duty_start', "$p/events", 'Nástup během aktivního výkonu.');
                    } else { $duty = true; $dutyPath = "$p/events"; }
                }
            }
        }
        if ($break) { $add('unclosed_break', $breakPath, 'Neuzavřená BP.'); }
        if ($duty) { $add('unclosed_duty', $dutyPath, 'Neuzavřený osobní výkon.'); }
        return $errors ? ['valid'=>false,'errors'=>$errors,'identity'=>null,'warnings'=>$warnings] : array_replace($result,['warnings'=>$warnings]);
    }
}
