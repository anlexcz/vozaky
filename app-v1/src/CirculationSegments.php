<?php
declare(strict_types=1);
namespace Vozaky;

/** Internal iterator over validated, unredacted circulation data. */
final class CirculationSegments
{
    public function iterate(array $data): \Generator
    {
        $duty = false;
        $break = false;
        foreach ($data['trips'] as $i => $trip) {
            foreach ($trip['stops'] as $j => $stop) {
                if ($i !== 0 || $j !== 0) yield [
                    'trip_id'=>(int)$trip['id'],
                    'line'=>(int)$trip['line'],
                    'trip_index'=>$i,
                    'stop_index'=>$j,
                    'km'=>$stop['km'],
                    'personal'=>$duty && !$break,
                    'break'=>$break,
                ];
                // Incoming segment uses the state before arrival/departure events.
                $events = $stop['events'] ?? [];
                if (in_array('duty_end', $events, true)) $duty = false;
                if (in_array('break_start', $events, true)) $break = true;
                if (in_array('break_end', $events, true)) $break = false;
                if (in_array('duty_start', $events, true)) $duty = true;
            }
        }
    }
}
