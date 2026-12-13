<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Data\Decimal;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\Tenant;
use App\Models\User;

class LeasingTenantsDataset extends RealEstateDataset
{
    public function key(): string
    {
        return 'leasing.tenants';
    }

    public function title(): string
    {
        return 'Tenant directory';
    }

    public function description(): string
    {
        return 'One row per tenant: code, name, type, company, phone, email, nationality, the lease in force today (unit, building, rent), '
            .'number of leases in force, and outstanding invoice balance. Filter with has_active_lease, with_balance, tenant_type, search.';
    }

    public function params(): ObjectNode
    {
        return S::obj([
            'search' => S::str(100)->nullable()->describe('Matches name, code, company, email or ID/CR number.'),
            'tenant_type' => S::str(50)->nullable()->describe('Exact tenant type, e.g. "individual" or "company".'),
            'has_active_lease' => S::bool()->nullable()->describe('true = only tenants with a lease in force; false = only those without.'),
            'with_balance' => S::bool()->nullable()->describe('true = only tenants whose outstanding invoice balance is above zero.'),
            'limit' => self::limitParam(1000),
        ]);
    }

    public function columns(): array
    {
        return [
            Column::integer('tenant_id', 'Tenant ID'),
            Column::string('tenant_code', 'Code'),
            Column::string('tenant', 'Name'),
            Column::string('tenant_type', 'Type'),
            Column::string('company', 'Company'),
            Column::string('phone', 'Phone'),
            Column::string('email', 'Email'),
            Column::string('nationality', 'Nationality'),
            Column::integer('active_leases', 'Leases in force'),
            Column::string('lease_no', 'Current lease'),
            Column::string('building', 'Building'),
            Column::string('unit', 'Unit'),
            Column::money('rent_per_month', 'Rent / month', 'BHD', 3, 'Summed over every lease in force.'),
            Column::money('outstanding', 'Outstanding invoices', 'BHD', 3, 'Sum of invoice balance due; excludes EWA bills.'),
        ];
    }

    public function dependsOn(): array
    {
        return ['tenants', 'lease_contracts', 'invoices', 'payments', 'invoice_notes', 'property_units', 'buildings'];
    }

    public function calculation(): ?string
    {
        return 'Outstanding is the tenants page figure: Σ over all the tenant\'s invoices (any status, any date) of total incl. VAT − payments − credit notes + debit notes. '
            .'It does not include EWA bills or tenant-level notes; see finance.outstanding_by_tenant for the ageing view that does.';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        $limit = $this->limit($params, 1000);

        $q = Tenant::query()->orderBy('name');
        if ($s = $params['search'] ?? null) {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('tenant_code', 'like', "%{$s}%")
                ->orWhere('company_name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")->orWhere('id_cr_number', 'like', "%{$s}%"));
        }
        if ($type = $params['tenant_type'] ?? null) {
            $q->where('tenant_type', $type);
        }
        if (isset($params['has_active_lease'])) {
            $today = now()->toDateString();
            $cond = fn ($l) => $l->whereDate('lease_start_date', '<=', $today)->whereDate('lease_end_date', '>=', $today);
            $params['has_active_lease'] ? $q->whereHas('leaseContracts', $cond) : $q->whereDoesntHave('leaseContracts', $cond);
        }

        $tenants = $q->get();
        $balances = self::invoiceBalances($tenants->pluck('id')->all());

        $active = Support::activeLeases()->whereIn('tenant_id', $tenants->pluck('id'))
            ->with(['propertyUnit:id,building_id,unit_name', 'propertyUnit.building:id,property_name'])
            ->orderBy('lease_start_date')->get()->groupBy('tenant_id');

        $rows = [];
        foreach ($tenants as $t) {
            $outstanding = $balances[$t->id] ?? '0';
            if (! empty($params['with_balance']) && Decimal::cmp($outstanding, '0.0005') < 0) {
                continue;
            }
            $leases = $active[$t->id] ?? collect();
            $first = $leases->first();
            $rows[] = [
                'tenant_id' => $t->id,
                'tenant_code' => $t->tenant_code,
                'tenant' => $t->name,
                'tenant_type' => $t->tenant_type,
                'company' => $t->company_name,
                'phone' => $t->phone,
                'email' => $t->email,
                'nationality' => $t->nationality_country,
                'active_leases' => $leases->count(),
                'lease_no' => $first?->lease_agreement_no,
                'building' => $first ? ($first->propertyUnit?->building?->property_name ?? $first->property_name) : null,
                'unit' => $first ? ($first->propertyUnit?->unit_name ?? $first->unit) : null,
                'rent_per_month' => $leases->isEmpty() ? null : Decimal::sum($leases->pluck('rent_per_month')),
                'outstanding' => $outstanding,
            ];
            if (count($rows) >= $limit) {
                break;
            }
        }

        return DataFrame::make($this->columns(), $rows);
    }

    /**
     * Σ invoice balance_due per tenant, in one query.
     *
     * @param  list<int>  $tenantIds
     * @return array<int, string>
     */
    public static function invoiceBalances(array $tenantIds): array
    {
        $out = [];
        if ($tenantIds === []) {
            return $out;
        }
        foreach (array_chunk($tenantIds, 500) as $chunk) {
            Support::invoicesWithTotals()->whereIn('tenant_id', $chunk)
                ->get(['id', 'tenant_id', 'amount', 'vat_amount'])
                ->each(function ($i) use (&$out) {
                    $out[$i->tenant_id] = Decimal::add($out[$i->tenant_id] ?? '0', Support::invoiceBalance($i));
                });
        }

        return $out;
    }
}
