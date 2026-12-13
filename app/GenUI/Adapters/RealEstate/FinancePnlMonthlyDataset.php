<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\User;
use App\Services\DashboardAnalyticsService;
use Illuminate\Support\Carbon;

class FinancePnlMonthlyDataset extends RealEstateDataset
{
    public function __construct(private DashboardAnalyticsService $analytics) {}

    public function key(): string
    {
        return 'finance.pnl_monthly';
    }

    public function title(): string
    {
        return 'Monthly profit & loss';
    }

    public function description(): string
    {
        return 'Cash-basis income, expenses and net profit per calendar month of one year (default: this year), portfolio-wide or for one building. '
            .'Also credit and debit notes issued per month. Months after today are omitted (the current month runs to today). '
            .'Same figures as the dashboard chart and the Profit & Loss report.';
    }

    public function area(): string
    {
        return 'reports';
    }

    public function params(): ObjectNode
    {
        return S::obj([
            'year' => self::yearParam(),
            'building_id' => self::idParam('Only this building.'),
        ]);
    }

    public function exampleParams(): array
    {
        return ['year' => (int) date('Y')];
    }

    public function columns(): array
    {
        return [
            Column::string('month', 'Month', 'YYYY-MM'),
            Column::string('month_label', 'Month name'),
            Column::integer('month_number', 'Month no.'),
            Column::money('income', 'Income'),
            Column::money('expenses', 'Expenses'),
            Column::money('profit', 'Net profit'),
            Column::money('credit_notes', 'Credit notes'),
            Column::money('debit_notes', 'Debit notes'),
        ];
    }

    public function dependsOn(): array
    {
        return ['payments', 'ewa_payments', 'invoices', 'ewa_bills', 'maintenance_requests', 'expenses', 'revenues', 'invoice_notes', 'buildings', 'lease_contracts'];
    }

    public function calculation(): ?string
    {
        return 'Income = cash received in the month (invoice payments by invoice type + EWA payments) + manually logged revenue. '
            .'Expenses = landlord share of EWA bills by reading date + approved maintenance (selected quotation, by request date) + manually logged expenses. '
            .'Profit = income − expenses. Credit/debit notes are shown separately and are not part of profit.';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        $year = (int) ($params['year'] ?? Carbon::today()->year);
        $series = $this->analytics->monthlySeries($year, $params['building_id'] ?? null);

        $rows = [];
        for ($m = 1; $m <= 12; $m++) {
            $i = $m - 1;
            if ($series['income'][$i] === null) {
                continue;
            }
            $rows[] = [
                'month' => sprintf('%04d-%02d', $year, $m),
                'month_label' => $series['labels'][$i],
                'month_number' => $m,
                'income' => $series['income'][$i],
                'expenses' => $series['expenses'][$i],
                'profit' => $series['profit'][$i],
                'credit_notes' => $series['credits'][$i],
                'debit_notes' => $series['debits'][$i],
            ];
        }

        $from = Carbon::create($year, 1, 1);
        $to = Carbon::create($year, 12, 31)->min(Carbon::today());
        if ($to->lt($from)) {
            $to = $from->copy();
        }

        $building = self::building($params['building_id'] ?? null);

        return DataFrame::make($this->columns(), $rows, [
            'period' => self::periodMeta($from, $to),
            'title' => "Monthly P&L {$year}".($building ? ' — '.$building->property_name : ''),
            'currency' => 'BHD',
        ]);
    }
}
