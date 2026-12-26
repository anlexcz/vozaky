<?php
declare(strict_types=1);
namespace Vozaky;

/** Internal service. Never expose results without kilometers permission. */
final class MileageAggregator
{
    public function summarize(string $json): array
    {
        if (!(new Validator())->validate($json)['valid']) {
            throw new \InvalidArgumentException('Neplatný oběh.');
        }
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $empty = ['known_km'=>0.0, 'unknown_segments'=>0];
        $total = $empty;
        $trips = [];
        foreach ($data['trips'] as $trip) {
            $trips[(int)$trip['id']] = $empty;
        }
        foreach ((new CirculationSegments())->iterate($data) as $segment) {
            self::add($total, $segment['km']);
            self::add($trips[$segment['trip_id']], $segment['km']);
        }
        return ['total'=>self::finish($total), 'trips'=>array_map(self::finish(...), $trips)];
    }

    private static function add(array &$sum, int|float|null $km): void
    {
        if ($km === null) {
            $sum['unknown_segments']++;
        } else {
            $sum['known_km'] += $km;
            if (!is_finite($sum['known_km'])) throw new \OverflowException('Vzdálenost mimo rozsah.');
        }
    }

    private static function finish(array $sum): array
    {
        return $sum + ['complete'=>$sum['unknown_segments'] === 0];
    }
}
