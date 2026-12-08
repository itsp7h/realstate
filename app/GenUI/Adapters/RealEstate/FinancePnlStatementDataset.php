<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Data\Decimal;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\User;
use App\Services\ProfitLossService;

class FinancePnlStatementDataset extends RealEstateDataset
{
    public const LINES = [
        'revenue' => [
            'rent_collected' => 'Rent collected',
            'utilities_collected' => 'Utilities collected',
            'other_collected' => 'Other invoices collected',
            'ewa_collected' => 'EWA collected',
            'manual_revenue' => 'Other revenue (logged)',
        ],
        'expenses' => [
            'ewa_landlord_expense' => 'EWA — landlord share',
            'maintenance_expense' => 'Maintenance (approved)',
            'manual_expense' => 'Other expenses (logged)',
        ],
    ];

    public function __construct(private ProfitLossService $profitLoss) {}

    public function key(): string
    {
        return 'finance.pnl_statement';
    }

    public function title(): string
    {
        return 'Profit & loss statement';
    }

    public function description(): string
    {
        return 'The Profit & Loss report as line items for a date range (default: 1 Jan this year to today): one row per revenue and expense line, '
            .'then total revenue, total expenses and net profit rows (row_type distinguishes them). Optionally scoped to building_id, tenant_id or unit_id.';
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
            'building_id' => self::idParam('Only this building.'),
            'tenant_id' => self::idParam('Only this tenant (logged revenue/expenses are excluded when set).'),
            'unit_id' => self::idParam('Only this unit.'),
        ]);
    }

    public function columns(): array
    {
        return [
            Column::string('section', 'Section', 'revenue | expenses | total'),
            Column::string('line_key', 'Line key'),
            Column::string('line', 'Line'),
            Column::money('amount', 'Amount'),
            Column::money('signed_amount', 'Signed amount', 'BHD', 3, 'Line items only: revenue positive, expenses negative; empty on subtotal and total rows. Filter row_type = line and use this for a waterfall from income to profit.'),
            Column::string('row_type', 'Row type', 'line | subtotal | total'),
            Column::integer('sort_order', 'Order'),
        ];
    }

    public function dependsOn(): array
    {
        return ['payments', 'ewa_payments', 'invoices', 'ewa_bills', 'maintenance_requests', 'expenses', 'revenues', 'buildings', 'property_units', 'lease_contracts'];
    }

    public function calculation(): ?string
    {
        return 'Cash basis: revenue is recognised when a payment is received (invoice payments split by invoice type, EWA payments) plus logged revenue. '
            .'Expenses: landlord share of EWA bills by reading date, approved maintenance by request date (selected quotation), logged expenses. '
            .'Building filter matches invoices/EWA bills by property name. With tenant_id, maintenance is NOT tenant-scoped (it is the whole portfolio\'s, or the building\'s).';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        [$from, $to] = $this->period($params);
        $st = $this->profitLoss->build($from, $to, $params['building_id'] ?? null, $params['tenant_id'] ?? null, $params['unit_id'] ?? null);

        $rows = [];
        $n = 0;
        foreach (self::LINES as $section => $lines) {
            foreach ($lines as $key => $label) {
                $amount = $st[$section][$key];
                $rows[] = ['section' => $section, 'line_key' => $key, 'line' => $label, 'amount' => $amount,
                    'signed_amount' => $section === 'expenses' ? Decimal::sub(0, $amount) : $amount, 'row_type' => 'line', 'sort_order' => ++$n];
            }
            $rows[] = $section === 'revenue'
                ? ['section' => 'revenue', 'line_key' => 'total_revenue', 'line' => 'Total revenue', 'amount' => $st['total_revenue'], 'signed_amount' => null, 'row_type' => 'subtotal', 'sort_order' => ++$n]
                : ['section' => 'expenses', 'line_key' => 'total_expense', 'line' => 'Total expenses', 'amount' => $st['total_expense'], 'signed_amount' => null, 'row_type' => 'subtotal', 'sort_order' => ++$n];
        }
        $rows[] = ['section' => 'total', 'line_key' => 'net_profit', 'line' => 'Net profit', 'amount' => $st['net_profit'], 'signed_amount' => null, 'row_type' => 'total', 'sort_order' => ++$n];

        return DataFrame::make($this->columns(), $rows, ['period' => self::periodMeta($from, $to), 'currency' => 'BHD']);
    }
}
