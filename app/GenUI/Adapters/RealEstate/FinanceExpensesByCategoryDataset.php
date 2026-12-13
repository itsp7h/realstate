<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Data\Decimal;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\Expense;
use App\Models\User;

class FinanceExpensesByCategoryDataset extends RealEstateDataset
{
    public function key(): string
    {
        return 'finance.expenses_by_category';
    }

    public function title(): string
    {
        return 'Expenses by category';
    }

    public function description(): string
    {
        return 'Manually logged expenses (the Expenses module) totalled per category for a date range (default: 1 Jan this year to today), optionally one building: '
            .'category, label, amount, number of entries and share of total. Every category is listed, zero included. '
            .'Does NOT include maintenance jobs or the landlord share of EWA — see finance.pnl_statement for total expenses.';
    }

    public function area(): string
    {
        return 'accounting';
    }

    public function params(): ObjectNode
    {
        return S::obj([
            'date_from' => self::dateParam('Expense date from (default: 1 January this year).'),
            'date_to' => self::dateParam('Expense date to (default: today).'),
            'building_id' => self::idParam('Only this building.'),
        ]);
    }

    public function columns(): array
    {
        return [
            Column::string('category', 'Category key'),
            Column::string('category_label', 'Category'),
            Column::money('amount', 'Amount'),
            Column::integer('entries', 'Entries'),
            Column::percent('share_pct', 'Share of total'),
        ];
    }

    public function dependsOn(): array
    {
        return ['expenses'];
    }

    public function calculation(): ?string
    {
        return 'Σ amount of Expense records by expense date and category. These are the "Other expenses (logged)" line of the P&L.';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        [$from, $to] = $this->period($params);

        $expenses = Expense::query()
            ->whereDate('expense_date', '>=', $from->toDateString())->whereDate('expense_date', '<=', $to->toDateString())
            ->when($params['building_id'] ?? null, fn ($q, $v) => $q->where('building_id', $v))
            ->get(['id', 'category', 'amount'])
            ->groupBy('category');

        $categories = Expense::CATEGORIES + $expenses->keys()->mapWithKeys(fn ($k) => [$k => ucfirst(str_replace('_', ' ', (string) $k))])->all();
        $total = Decimal::sum($expenses->flatten()->pluck('amount'));

        $rows = [];
        foreach ($categories as $key => $label) {
            $group = $expenses[$key] ?? collect();
            $amount = Decimal::sum($group->pluck('amount'));
            $rows[] = [
                'category' => $key,
                'category_label' => $label,
                'amount' => $amount,
                'entries' => $group->count(),
                'share_pct' => Decimal::div(Decimal::mul($amount, 100), $total) ?? 0,
            ];
        }
        usort($rows, fn ($a, $b) => Decimal::cmp($b['amount'], $a['amount']));

        return DataFrame::make($this->columns(), $rows, [
            'period' => self::periodMeta($from, $to),
            'total' => Decimal::of($total, 3),
            'currency' => 'BHD',
        ]);
    }
}
