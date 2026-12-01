<?php

namespace App\Services\Reports;

/** Amounts stay in integer paisa through grouping and reconciliation. */
class ReportTable
{
    private array $groups = [];

    public function __construct(
        private array $columns,
        private array $amounts,
        private array $additive,
    ) {}

    public function add(array $values, string $samity = '', string $product = ''): void
    {
        $this->groups[$samity][$product][] = $values;
    }

    public function finish(): array
    {
        $rows = [];
        $grand = [];
        ksort($this->groups, SORT_NATURAL);
        foreach ($this->groups as $samity => $products) {
            $samityTotal = [];
            ksort($products, SORT_NATURAL);
            if ($samity !== '') {
                $rows[] = ['kind' => 'group', 'label' => "Samity: $samity"];
            }
            foreach ($products as $product => $entries) {
                $subtotal = [];
                if ($product !== '') {
                    $rows[] = ['kind' => 'group', 'label' => "Product: $product"];
                }
                foreach ($entries as $values) {
                    $rows[] = ['kind' => 'data', 'values' => $values];
                    foreach ($this->additive as $key) {
                        $value = $values[$key] ?? 0;
                        $subtotal[$key] = ($subtotal[$key] ?? 0) + $value;
                        $samityTotal[$key] = ($samityTotal[$key] ?? 0) + $value;
                        $grand[$key] = ($grand[$key] ?? 0) + $value;
                    }
                }
                if ($product !== '' && $subtotal) {
                    $rows[] = ['kind' => 'total', 'label' => 'Product-wise Sub Total', 'values' => $subtotal];
                }
            }
            if ($samity !== '' && $samityTotal) {
                $rows[] = ['kind' => 'total', 'label' => 'Samity-wise Sub Total', 'values' => $samityTotal];
            }
        }
        if ($grand) {
            $rows[] = ['kind' => 'total', 'label' => 'Grand Total', 'values' => $grand];
        }

        return ['columns' => $this->columns, 'amounts' => $this->amounts, 'rows' => $rows];
    }
}
