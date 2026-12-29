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
        $personal = $empty;
        $break = $empty;
        $trips = [];
        $personalTrips = [];
        $breakTrips = [];
        foreach ($data['trips'] as $trip) {
            $trips[(int)$trip['id']] = $empty;
            $personalTrips[(int)$trip['id']] = $empty;
            $breakTrips[(int)$trip['id']] = $empty;
        }
        foreach ((new CirculationSegments())->iterate($data) as $segment) {
            self::add($total, $segment['km']);
            self::add($trips[$segment['trip_id']], $segment['km']);
            if ($segment['personal']) {
                self::add($personal, $segment['km']);
                self::add($personalTrips[$segment['trip_id']], $segment['km']);
            }
            if ($segment['break']) {
                self::add($break, $segment['km']);
                self::add($breakTrips[$segment['trip_id']], $segment['km']);
            }
        }
        $first = $data['trips'][0];
        $last = $data['trips'][count($data['trips'])-1];
        foreach (['departure'=>$first,'return'=>$last] as $type=>$trip) {
            $field=$type.'_km';
            if (!array_key_exists($field,$data)) continue;
            $km=$data[$field];
            $id=(int)$trip['id'];
            self::add($total,$km);
            self::add($trips[$id],$km);
            if (($data[$type.'_personal'] ?? false) === true) {
                self::add($personal,$km);
                self::add($personalTrips[$id],$km);
            }
        }
        $lines = [];
        $groups = [];
        $group = -1;
        $previousChain = false;
        foreach ($data['trips'] as $trip) {
            $line = (int)$trip['line'];
            $id = (int)$trip['id'];
            $lines[$line] ??= self::bucket();
            if (!$previousChain && ($group < 0 || $groups[$group]['last_line'] !== $line)) {
                $group++;
                $groups[$group] = ['lines'=>[], 'trip_ids'=>[], 'last_line'=>$line] + self::bucket();
            }
            $groups[$group]['last_line'] = $line;
            if (!in_array($line,$groups[$group]['lines'],true)) $groups[$group]['lines'][]=$line;
            $groups[$group]['trip_ids'][]=$id;
            $part = ['total'=>$trips[$id], 'personal'=>$personalTrips[$id], 'break'=>$breakTrips[$id]];
            self::merge($lines[$line],$part);
            self::merge($groups[$group],$part);
            $last = $trip['stops'][count($trip['stops'])-1];
            $previousChain = in_array('chain',$last['events']??[],true);
        }
        foreach ($groups as &$g) unset($g['last_line']);
        unset($g);
        return ['lines'=>array_map(self::finishBucket(...),$lines),
            'groups'=>array_map(self::finishBucket(...),$groups), 'total'=>self::finish($total), 'trips'=>array_map(self::finish(...), $trips),
            'personal'=>self::finish($personal), 'personal_trips'=>array_map(self::finish(...), $personalTrips),
            'break'=>self::finish($break), 'break_trips'=>array_map(self::finish(...), $breakTrips)];
    }

    /** Aggregate unique validated circulations of one operating date. */
    public function summarizeDay(string $date, iterable $jsons): array
    {
        $day = self::bucket();
        $lines = [];
        $seen = [];
        foreach ($jsons as $json) {
            $r = $this->summarize($json);
            $d = json_decode($json,true,512,JSON_THROW_ON_ERROR);
            if ($d['date'] !== $date) throw new \InvalidArgumentException('Jiné provozní datum.');
            $key = (int)$d['trips'][0]['line'].'-'.(int)$d['order'];
            if (isset($seen[$key])) throw new \InvalidArgumentException('Duplicitní oběh.');
            $seen[$key] = true;
            self::merge($day,$r);
            foreach ($r['lines'] as $line=>$part) {
                $lines[$line] ??= self::bucket();
                self::merge($lines[$line],$part);
            }
        }
        return ['date'=>$date,'circulation_count'=>count($seen),
            'lines'=>array_map(self::finishBucket(...),$lines)] + self::finishBucket($day);
    }

    private static function bucket(): array
    {
        return array_fill_keys(['total','personal','break'],['known_km'=>0.0,'unknown_segments'=>0]);
    }

    private static function merge(array &$target,array $source): void
    {
        foreach (['total','personal','break'] as $key) {
            self::add($target[$key],$source[$key]['known_km']);
            $target[$key]['unknown_segments'] += $source[$key]['unknown_segments'];
        }
    }

    private static function finishBucket(array $bucket): array
    {
        foreach (['total','personal','break'] as $key) $bucket[$key]=self::finish($bucket[$key]);
        return $bucket;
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
