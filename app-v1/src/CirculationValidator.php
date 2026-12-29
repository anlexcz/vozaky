<?php
declare(strict_types=1);
namespace Vozaky;

final class CirculationValidator
{
    public function validate(string $json): array
    {
        $result = (new StructuralValidator())->validate($json);
        if (!$result['valid']) { return $result + ['identity'=>null]; }
        $data = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        $errors = [];
        $add = static function(string $code, string $path, string $message) use (&$errors): void {
            if (count($errors)>=100) return;
            $errors[] = compact('code', 'path', 'message');
        };
        $ids = [];
        $lines = [];
        $previous = null;
        foreach ($data->trips as $i => $trip) {
            $path = "/trips/$i";
            $id = (string)(int)$trip->id;
            if (isset($ids[$id])) {
                $add('duplicate_trip_id', "$path/id", 'ID spoje se opakuje.');
            }
            $ids[$id] = true;
            $lines[(string)(int)$trip->line] = true;
            foreach ($trip->stops as $j => $stop) {
                $p = "$path/stops/$j";
                $arrival = $stop->arrival ?? $stop->time ?? null;
                if ($arrival !== null && isset($stop->time) && strcmp($arrival, $stop->time) > 0) {
                    $add('arrival_after_departure', "$p/arrival", 'Příjezd je později než odjezd.');
                }
                if ($arrival !== null && $previous !== null && strcmp($arrival, $previous) < 0) {
                    $add('chronology', "$p/".(isset($stop->arrival) ? 'arrival' : 'time'), 'Čas předchází odjezdu z předchozího bodu.');
                }
                $previous = $stop->time ?? $arrival ?? $previous;
            }
        }
        $declared = array_map(static fn($n)=>(int)$n, $data->lines);
        $actual = array_map('intval', array_keys($lines));
        sort($declared); sort($actual);
        if ($declared !== $actual) {
            $add('lines_mismatch', '/lines', 'Deklarované linky neodpovídají linkám spojů.');
        }
        $identity = null;
        if (!$errors) {
            $line = (int)$data->trips[0]->line;
            $order = (int)$data->order;
            $date = $data->date;
            $identity = ['date'=>$date,'line'=>$line,'order'=>$order,
                'filename'=>str_replace('-', '', substr($date, 2))."-$line-$order.json"];
        }
        return ['valid'=>!$errors,'errors'=>$errors,'identity'=>$identity];
    }
}
