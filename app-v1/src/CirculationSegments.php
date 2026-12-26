<?php
declare(strict_types=1);
namespace Vozaky;

/** Internal iterator over validated, unredacted circulation data. */
final class CirculationSegments
{
    public function iterate(array $data): \Generator
    {
        foreach ($data['trips'] as $i => $trip) {
            foreach ($trip['stops'] as $j => $stop) {
                if ($i === 0 && $j === 0) continue;
                yield [
                    'trip_id'=>(int)$trip['id'],
                    'line'=>(int)$trip['line'],
                    'trip_index'=>$i,
                    'stop_index'=>$j,
                    'km'=>$stop['km'],
                ];
            }
        }
    }
}
