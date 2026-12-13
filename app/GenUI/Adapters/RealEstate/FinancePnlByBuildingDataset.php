<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\User;
use App\Services\ProfitLossService;

class FinancePnlByBuildingDataset extends RealEstateDataset
{
    public function __construct(private ProfitLossService $profitLoss) {}

    public function key(): string
    {
        return 'finance.pnl_by_building';
    }

    public function title(): string
    {
        return 'Profit & loss by building';
    }

    public function description(): string
    {
        return 'One row per building for a date range (default: 1 Jan this year to today): each revenue line (rent, utilities, other, EWA collected, logged revenue), '
            .'each expense line (EWA landlord share, maintenance, logged expenses), totals and net profit. The P&L report\'s building breakdown.';
    }

    public function area(): string
    {
        return 'reports';
    }

    public function params(): ObjectNode
    {
        return S::obj([
            'date_from' => self::dateParam('Start date (default: 1 January this year).'),
            'date_to' => self::dateParam('End date (default: today).'),
        ]);
    }

    public function columns(): array
    {
        return array_merge([
            Column::integer('building_id', 'Building ID'),
            Column::string('building', 'Building'),
        ], self::moneyColumns());
    }

    /** @return list<Column> */
    public static function moneyColumns(): array
    {
        $cols = [];
        foreach (FinancePnlStatementDataset::LINES as $lines) {
            foreach ($lines as $key => $label) {
                $cols[] = Column::money($key, $label);
            }
        }
        $cols[] = Column::money('total_revenue', 'Total revenue');
        $cols[] = Column::money('total_expense', 'Total expenses');
        $cols[] = Column::money('net_profit', 'Net profit');

        return $cols;
    }

    public static function flatten(array $st): array
    {
        return $st['revenue'] + $st['expenses'] + [
            'total_revenue' => $st['total_revenue'],
            'total_expense' => $st['total_expense'],
            'net_profit' => $st['net_profit'],
        ];
    }

    public function dependsOn(): array
    {
        return ['buildings', 'payments', 'ewa_payments', 'invoices', 'ewa_bills', 'maintenance_requests', 'expenses', 'revenues', 'lease_contracts'];
    }

    public function calculation(): ?string
    {
        return 'Cash-basis P&L per building (ProfitLossService). Invoices and EWA bills are attributed to a building by their property name; '
            .'income on invoices whose property name matches no building appears in no row, so the rows can sum to less than the portfolio total.';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        [$from, $to] = $this->period($params);

        $rows = $this->profitLoss->byBuilding($from, $to)->map(fn (array $r) => [
            'building_id' => $r['building']->id,
            'building' => $r['building']->property_name,
        ] + self::flatten($r));

        return DataFrame::make($this->columns(), $rows, ['period' => self::periodMeta($from, $to), 'currency' => 'BHD']);
    }
}
