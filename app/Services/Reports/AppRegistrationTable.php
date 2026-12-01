<?php

namespace App\Services\Reports;

class AppRegistrationTable
{
    private const COUNTS = ['switch_count', 'single_count', 'bulk_count', 'total_registered'];

    public static function build(array $columns, array $records, string $sort, bool $ledger): array
    {
        $levels = match ($sort) {
            'zone' => ['zone', 'area'],
            'area' => ['area'],
            default => [],
        };
        if ($levels) {
            unset($columns['zone_name'], $columns['area_name']);
            if ($ledger) {
                $levels[] = 'branch';
                unset($columns['branch']);
            }
        }

        $rows = [];
        if ($records) {
            self::appendGroups($rows, $records, $levels, $ledger, $sort);
            $rows[] = self::total('Grand Total', $records, $ledger);
        }

        return ['columns' => $columns, 'rows' => $rows, 'amounts' => [], 'detail_count' => count($records)];
    }

    private static function appendGroups(array &$rows, array $records, array $levels, bool $ledger, string $sort): void
    {
        $level = array_shift($levels);
        if ($level === null) {
            foreach ($records as $record) {
                $rows[] = ['kind' => 'data', 'values' => $record];
            }
            return;
        }

        // Group by office identity while retaining the order of the database query.
        $groups = [];
        foreach ($records as $record) {
            $groups[$record[$level.'_id'] ?? 'unassigned'][] = $record;
        }
        foreach ($groups as $group) {
            $first = $group[0];
            $name = $first[$level === 'branch' ? 'branch' : $level.'_name'] ?: 'Unassigned';
            $label = ucfirst($level).': '.$name;
            if ($level === 'area' && $sort === 'area') {
                $label .= ' (Zone: '.($first['zone_name'] ?: 'Unassigned').')';
            }
            $rows[] = ['kind' => 'group', 'label' => $label, 'first_detail' => $first['serial'],
                'last_detail' => end($group)['serial']];
            self::appendGroups($rows, $group, $levels, $ledger, $sort);
            $rows[] = self::total(ucfirst($level).' Total', $group, $ledger);
        }
    }

    private static function total(string $label, array $records, bool $ledger): array
    {
        $end = end($records)['serial'];
        $row = ['kind' => 'total', 'label' => $label, 'first_detail' => $end, 'last_detail' => $end];
        if ($ledger) {
            $row['label'] .= ': '.number_format(count($records)).' registrations';
        } else {
            foreach (self::COUNTS as $key) {
                $row['values'][$key] = array_sum(array_column($records, $key));
            }
        }
        return $row;
    }

    /** Only detail records consume space on a preview page or in a PDF batch. */
    public static function window(array $rows, int $offset, int $limit): array
    {
        $end = $offset + $limit;
        return array_values(array_filter($rows, static function (array $row) use ($offset, $end) {
            $first = $row['first_detail'] ?? $row['values']['serial'];
            $last = $row['last_detail'] ?? $first;
            return $last > $offset && $first <= $end;
        }));
    }
}
