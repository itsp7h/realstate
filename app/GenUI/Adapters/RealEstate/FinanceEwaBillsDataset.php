<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\EwaBill;
use App\Models\User;

class FinanceEwaBillsDataset extends RealEstateDataset
{
    public const STATUSES = ['issued', 'partially_paid', 'paid', 'overdue', 'cancelled'];

    public function key(): string
    {
        return 'finance.ewa_bills';
    }

    public function title(): string
    {
        return 'EWA bills';
    }

    public function description(): string
    {
        return 'Electricity & water (EWA) bills recharged to tenants, newest reading first: billing period, reading/due dates, tenant, building, unit, '
            .'consumption, electricity and water charges, total, EWA cap, tenant share, landlord share, paid and balance due. '
            .'Filter by reading-date range (default: 1 Jan this year to today), building_id, tenant_id, status. Group by month/building/tenant with transforms.';
    }

    public function area(): string
    {
        return 'accounting';
    }

    public function params(): ObjectNode
    {
        return S::obj([
            'date_from' => self::dateParam('Reading date from (default: 1 January this year).'),
            'date_to' => self::dateParam('Reading date to (default: today).'),
            'building_id' => self::idParam('Only this building (matched by property name on the bill).'),
            'tenant_id' => self::idParam('Only bills on this tenant\'s leases.'),
            'status' => S::enum(self::STATUSES)->nullable(),
            'limit' => self::limitParam(2000),
        ]);
    }

    public function columns(): array
    {
        return [
            Column::string('bill_number', 'Bill no.'),
            Column::string('billing_period', 'Billing period'),
            Column::date('reading_date', 'Reading date'),
            Column::string('month', 'Month', 'YYYY-MM of the reading date'),
            Column::date('due_date', 'Due date'),
            Column::string('reading_type', 'Reading', 'actual | estimated'),
            Column::integer('tenant_id', 'Tenant ID'),
            Column::string('tenant', 'Tenant'),
            Column::string('building', 'Building'),
            Column::string('unit', 'Unit'),
            Column::string('ewa_account_number', 'EWA account'),
            Column::decimal('elec_consumption', 'Electricity (kWh)', 0, null, 'kWh'),
            Column::decimal('water_consumption', 'Water (m³)', 3, null, 'm³'),
            Column::money('elec_charges', 'Electricity charges'),
            Column::money('water_charges', 'Water charges'),
            Column::money('total_amount', 'Bill total'),
            Column::money('ewa_cap', 'EWA cap'),
            Column::money('tenant_portion', 'Tenant share'),
            Column::money('landlord_portion', 'Landlord share'),
            Column::money('paid', 'Paid'),
            Column::money('balance_due', 'Balance due'),
            Column::string('status', 'Status'),
        ];
    }

    public function dependsOn(): array
    {
        return ['ewa_bills', 'ewa_payments', 'lease_contracts', 'buildings'];
    }

    public function calculation(): ?string
    {
        return 'Tenant share = stored tenant portion (bill total minus the lease\'s EWA cap) or the full total when none is stored; landlord share = total − tenant share (min 0) '
            .'and is a P&L expense; balance due = max(0, tenant share − EWA payments). EWA carries no VAT.';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        [$from, $to] = $this->period($params);
        $limit = $this->limit($params, 2000);

        $q = Support::ewaBillsWithTotals()->with('leaseContract:id,tenant_id')
            ->whereDate('reading_date', '>=', $from->toDateString())->whereDate('reading_date', '<=', $to->toDateString())
            ->when($params['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($params['tenant_id'] ?? null, fn ($q, $v) => $q->whereHas('leaseContract', fn ($l) => $l->where('tenant_id', $v)));
        if (! empty($params['building_id'])) {
            $q->where('property_name', self::building($params['building_id'])?->property_name ?? "\0");
        }
        $q->orderByDesc('reading_date')->orderByDesc('id');
        $total = (clone $q)->count();

        $rows = $q->limit($limit)->get()->map(fn (EwaBill $b) => [
            'bill_number' => $b->bill_number,
            'billing_period' => $b->billing_period,
            'reading_date' => $b->reading_date,
            'month' => $b->reading_date?->format('Y-m'),
            'due_date' => $b->due_date,
            'reading_type' => $b->reading_type,
            'tenant_id' => $b->leaseContract?->tenant_id,
            'tenant' => $b->tenant_name,
            'building' => $b->property_name,
            'unit' => $b->unit,
            'ewa_account_number' => $b->ewa_account_number,
            'elec_consumption' => $b->elec_consumption,
            'water_consumption' => $b->water_consumption,
            'elec_charges' => $b->elec_charges,
            'water_charges' => $b->water_charges,
            'total_amount' => $b->total_amount,
            'ewa_cap' => $b->ewa_cap,
            'tenant_portion' => Support::ewaTenantPortion($b),
            'landlord_portion' => Support::ewaLandlordPortion($b),
            'paid' => $b->payments_sum ?? 0,
            'balance_due' => Support::ewaBalance($b),
            'status' => $b->status,
        ]);

        return DataFrame::make($this->columns(), $rows, [
            'period' => self::periodMeta($from, $to),
            'total_matching' => $total,
            'truncated' => $total > $limit,
            'currency' => 'BHD',
        ]);
    }
}
