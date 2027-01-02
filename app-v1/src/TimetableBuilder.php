<?php
declare(strict_types=1);
namespace Vozaky;

/** Builds ordered stop rows from a validated, role-projected circulation. */
final class TimetableBuilder
{
    /**
     * Row IDs are stable during this build, not persistent stop identifiers.
     * Each trip maps its stop indexes to distinct, increasing row positions.
     * Matching uses exact names and preserves every occurrence.
     */
    public function buildRows(array $data): array
    {
        $rows = [];
        $mappings = [];
        $nextId = 0;
        foreach ($data['trips'] as $trip) {
            $names = array_column($trip['stops'], 'name');
            $positions = [];
            foreach ($rows as $i => $row) {
                $positions[$row['name']][] = $i;
            }
            $cursor = 0;
            $pending = [];
            $insertions = [];
            $mapping = [];
            foreach ($names as $j => $name) {
                $matches = $positions[$name] ?? [];
                $at = self::lowerBound($matches, $cursor);
                if ($at === count($matches)) {
                    $pending[] = ['id'=>$nextId++, 'name'=>$name];
                    $mapping[$j] = $pending[count($pending)-1]['id'];
                    continue;
                }
                $index = $matches[$at];
                if ($pending) {
                    $insertions[$index] = $pending;
                    $pending = [];
                }
                $mapping[$j] = $rows[$index]['id'];
                $cursor = $index + 1;
            }
            if ($pending) $insertions[count($rows)] = $pending;
            $merged = [];
            foreach ($rows as $i => $row) {
                foreach ($insertions[$i] ?? [] as $newRow) $merged[] = $newRow;
                $merged[] = $row;
            }
            foreach ($insertions[count($rows)] ?? [] as $newRow) $merged[] = $newRow;
            $rows = $merged;
            $mappings[(int)$trip['id']] = $mapping;
        }
        $rowIndexes = [];
        foreach ($rows as $i => $row) $rowIndexes[$row['id']] = $i;
        foreach ($mappings as &$mapping) {
            foreach ($mapping as &$id) $id = $rowIndexes[$id];
            unset($id);
        }
        unset($mapping);
        return ['rows'=>$rows, 'trip_rows'=>$mappings];
    }

    /**
     * Sparse columns: absent row key means the trip does not visit that row.
     * Input must already be validated and projected for the authenticated role.
     * Never reconstruct redacted fields or derive mileage from missing values.
     */
    public function build(array $data, bool $showPersonal=false): array
    {
        $layout = $this->buildRows($data);
        $columns = [];
        foreach ($data['trips'] as $trip) {
            $id = (int)$trip['id'];
            $cells = [];
            $last = count($trip['stops']) - 1;
            foreach ($trip['stops'] as $j => $stop) {
                $row = $layout['trip_rows'][$id][$j];
                $cell = array_intersect_key($stop, array_flip(['time','arrival','events','note','km','loop','depot']));
                $cell['stop_index'] = $j;
                $cell['first'] = $j === 0;
                $cell['last'] = $j === $last;
                if (isset($cell['arrival'],$cell['time'])) {
                    $cell['dwell_minutes'] = self::minutes($cell['time']) - self::minutes($cell['arrival']);
                }
                $cells[$row] = $cell;
            }
            $columns[] = ['trip_id'=>$id,'line'=>(int)$trip['line'],'cells'=>$cells];
        }
        $out = array_intersect_key($data,array_flip(['version','date','lines','order','public','note']));
        $out['rows'] = $layout['rows'];
        $out['columns'] = $columns;
        $out['display'] = (new ChainedTimetable())->build($data, $this, $showPersonal);
        $out['adaptive'] = (new AdaptiveTimetable())->build($out['display']);
        return $out;
    }

    private static function minutes(string $time): int
    {
        [$h,$m] = explode(':',$time);
        return (int)$h * 60 + (int)$m;
    }

    private static function lowerBound(array $values, int $target): int
    {
        $lo = 0;
        $hi = count($values);
        while ($lo < $hi) {
            $mid = intdiv($lo + $hi, 2);
            if ($values[$mid] < $target) $lo = $mid + 1;
            else $hi = $mid;
        }
        return $lo;
    }
}
