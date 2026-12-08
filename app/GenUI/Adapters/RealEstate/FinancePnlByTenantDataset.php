<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Data\Decimal;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\User;
use App\Services\ProfitLossService;

class FinancePnlByTenantDataset extends RealEstateDataset
{
    public function __construct(private ProfitLossService $profitLoss) {}

    public function key(): string
    {
        return 'finance.pnl_by_tenant';
    }

    public function title(): string
    {
        return 'Income by tenant';
    }

    public function description(): string
    {
        return 'One row per tenant for a date range (default: 1 Jan this year to today): cash collected from the tenant by line (rent, utilities, other, EWA), '
            .'the landlord share of that tenant\'s EWA bills, and net contribution. Tenants with no activity are omitted unless include_zero is true. '
            .'Optionally limited to one building.';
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
            'building_id' => self::idParam('Only income from this building.'),
            'include_zero' => S::bool()->nullable()->describe('Include tenants with no income or expense in the period.'),
        ]);
    }

    public function columns(): array
    {
        return [
            Column::integer('tenant_id', 'Tenant ID'),
            Column::string('tenant_code', 'Code'),
            Column::string('tenant', 'Tenant'),
            Column::money('rent_collected', 'Rent collected'),
            Column::money('utilities_collected', 'Utilities collected'),
            Column::money('other_collected', 'Other invoices collected'),
            Column::money('ewa_collected', 'EWA collected'),
            Column::money('total_revenue', 'Total collected'),
            Column::money('ewa_landlord_expense', 'EWA — landlord share'),
            Column::money('net_contribution', 'Net contribution'),
        ];
    }

    public function dependsOn(): array
    {
        return ['tenants', 'payments', 'ewa_payments', 'invoices', 'ewa_bills', 'lease_contracts', 'buildings'];
    }

    public function calculation(): ?string
    {
        return 'Per tenant, cash received in the period on the tenant\'s invoices (by invoice type) and EWA bills, minus the landlord\'s share of the tenant\'s EWA bills (by reading date). '
            .'Maintenance and logged expenses/revenue are not attributable to a tenant and are excluded, so net contribution is not a full profit figure.';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        [$from, $to] = $this->period($params);

        $rows = [];
        foreach ($this->profitLoss->byTenant($from, $to, $params['building_id'] ?? null) as $r) {
            $total = $r['total_revenue'];
            $ewaExp = $r['expenses']['ewa_landlord_expense'];
            if (empty($params['include_zero']) && abs($total) < 0.0005 && abs($ewaExp) < 0.0005) {
                continue;
            }
            $rows[] = [
                'tenant_id' => $r['tenant']->id,
                'tenant_code' => $r['tenant']->tenant_code,
                'tenant' => $r['tenant']->name,
                'rent_collected' => $r['revenue']['rent_collected'],
                'utilities_collected' => $r['revenue']['utilities_collected'],
                'other_collected' => $r['revenue']['other_collected'],
                'ewa_collected' => $r['revenue']['ewa_collected'],
                'total_revenue' => $total,
                'ewa_landlord_expense' => $ewaExp,
                'net_contribution' => Decimal::sub($total, $ewaExp),
            ];
        }

        return DataFrame::make($this->columns(), $rows, ['period' => self::periodMeta($from, $to), 'currency' => 'BHD']);
    }
}
