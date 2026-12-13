<?php

namespace Tests\Support\GenUI;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Data\Dataset;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\User;

/** Deterministic synthetic dataset for engine tests (no database). */
class FakeMonthlyDataset extends Dataset
{
    public static array $rows = [
        ['month' => '2026-01', 'building' => 'Alpha', 'income' => '1000.100', 'expenses' => '400.050', 'units' => 10],
        ['month' => '2026-02', 'building' => 'Alpha', 'income' => '1200.200', 'expenses' => '500.000', 'units' => 10],
        ['month' => '2026-01', 'building' => 'Beta', 'income' => '800.000', 'expenses' => '900.500', 'units' => 6],
        ['month' => '2026-02', 'building' => 'Beta', 'income' => '0.000', 'expenses' => '100.000', 'units' => 6],
    ];

    public function key(): string
    {
        return 'test.monthly';
    }

    public function title(): string
    {
        return 'Synthetic monthly figures';
    }

    public function description(): string
    {
        return 'Test fixture.';
    }

    public function area(): string
    {
        return 'accounting';
    }

    public function params(): ObjectNode
    {
        return S::obj(['year' => S::int(2000, 2100), 'building' => S::str(40), 'date_from' => S::date(), 'date_to' => S::date()]);
    }

    public function dependsOn(): array
    {
        return ['invoices'];
    }

    public function columns(): array
    {
        return [
            Column::string('month', 'Month'),
            Column::string('building', 'Building'),
            Column::money('income', 'Income'),
            Column::money('expenses', 'Expenses'),
            Column::integer('units', 'Units'),
        ];
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        $rows = self::$rows;
        if (isset($params['building'])) {
            $rows = array_values(array_filter($rows, fn ($r) => $r['building'] === $params['building']));
        }

        return DataFrame::make($this->columns(), $rows, ['period' => ['from' => '2026-01-01', 'to' => '2026-02-28']]);
    }
}
