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
