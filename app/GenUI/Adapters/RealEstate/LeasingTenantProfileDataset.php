<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Data\Decimal;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\EwaBill;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantLedgerService;
use Illuminate\Support\Carbon;

class LeasingTenantProfileDataset extends RealEstateDataset
{
    public function __construct(private TenantLedgerService $ledger) {}

    public function key(): string
    {
        return 'leasing.tenant_profile';
    }

    public function title(): string
    {
        return 'Tenant profile';
    }

    public function description(): string
    {
        return 'One row for one tenant (tenant_id required): identity and contacts, the lease in force (unit, building, dates, rent), lease counts, '
            .'and balances — invoices billed/paid/outstanding, EWA outstanding, overdue invoice count and the all-time ledger balance. '
            .'Returns no rows if the tenant does not exist.';
    }

    public function params(): ObjectNode
    {
        return S::obj(['tenant_id' => S::int(1)->describe('The tenant to profile.')], ['tenant_id']);
    }

    public function exampleParams(): array
    {
        return ['tenant_id' => 1];
    }

    public function columns(): array
    {
        return [
            Column::integer('tenant_id', 'Tenant ID'),
            Column::string('tenant_code', 'Code'),
            Column::string('tenant', 'Name'),
            Column::string('tenant_type', 'Type'),
            Column::string('company', 'Company'),
            Column::string('id_cr_number', 'ID / CR no.'),
            Column::string('phone', 'Phone'),
            Column::string('email', 'Email'),
            Column::string('nationality', 'Nationality'),
            Column::string('address', 'Address'),
            Column::integer('total_leases', 'Leases (all time)'),
            Column::integer('active_leases', 'Leases in force'),
            Column::string('lease_no', 'Current lease'),
            Column::string('building', 'Building'),
            Column::string('unit', 'Unit'),
            Column::date('lease_start', 'Lease start'),
            Column::date('lease_end', 'Lease end'),
            Column::money('rent_per_month', 'Rent / month', 'BHD', 3, 'Summed over leases in force.'),
            Column::money('security_deposit', 'Security deposit'),
            Column::money('total_invoiced', 'Invoiced (incl. VAT)'),
            Column::money('total_paid', 'Paid against invoices'),
            Column::money('invoice_outstanding', 'Invoice balance due'),
            Column::integer('overdue_invoices', 'Overdue invoices'),
            Column::money('ewa_outstanding', 'EWA balance due'),
            Column::money('ledger_balance', 'Ledger balance', 'BHD', 3, 'Closing balance of the full tenant ledger (rent, EWA, payments, notes).'),
        ];
    }

    public function dependsOn(): array
    {
        return ['tenants', 'lease_contracts', 'invoices', 'payments', 'invoice_notes', 'ewa_bills', 'ewa_payments', 'property_units', 'buildings'];
    }

    public function calculation(): ?string
    {
        return 'Invoice balance due = Σ (total incl. VAT − payments − credit notes + debit notes) over all the tenant\'s invoices, any status. '
            .'EWA balance due = Σ max(0, tenant portion − EWA payments) over bills on the tenant\'s leases. '
            .'Ledger balance is the closing running balance of the Tenant Ledger report over all history.';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        $tenant = Tenant::find($params['tenant_id'] ?? 0);
        if (! $tenant) {
            return DataFrame::make($this->columns(), [], ['not_found' => true]);
        }

        $leases = $tenant->leaseContracts()->with(['propertyUnit:id,building_id,unit_name', 'propertyUnit.building:id,property_name'])->get();
        $active = $leases->filter(fn ($l) => in_array($l->status, ['active', 'expiring'], true))->sortBy('lease_start_date')->values();
        $current = $active->first();

        $invoices = Support::invoicesWithTotals()->where('tenant_id', $tenant->id)->get();
        $ewa = Support::ewaBillsWithTotals()->whereHas('leaseContract', fn ($q) => $q->where('tenant_id', $tenant->id))->get();

        $ledger = $this->ledger->buildTransactionLedger($tenant, Carbon::parse(self::HISTORY_START), Carbon::today()->endOfDay());

        $row = [
            'tenant_id' => $tenant->id,
            'tenant_code' => $tenant->tenant_code,
            'tenant' => $tenant->name,
            'tenant_type' => $tenant->tenant_type,
            'company' => $tenant->company_name,
            'id_cr_number' => $tenant->id_cr_number,
            'phone' => $tenant->phone,
            'email' => $tenant->email,
            'nationality' => $tenant->nationality_country,
            'address' => $tenant->address,
            'total_leases' => $leases->count(),
            'active_leases' => $active->count(),
            'lease_no' => $current?->lease_agreement_no,
            'building' => $current ? ($current->propertyUnit?->building?->property_name ?? $current->property_name) : null,
            'unit' => $current ? ($current->propertyUnit?->unit_name ?? $current->unit) : null,
            'lease_start' => $current?->lease_start_date,
            'lease_end' => $current?->current_end_date,
            'rent_per_month' => $active->isEmpty() ? null : Decimal::sum($active->pluck('rent_per_month')),
            'security_deposit' => $current?->security_deposit,
            'total_invoiced' => Decimal::sum($invoices->map(fn ($i) => Support::invoiceTotal($i))),
            'total_paid' => Decimal::sum($invoices->pluck('payments_sum')),
            'invoice_outstanding' => Decimal::sum($invoices->map(fn ($i) => Support::invoiceBalance($i))),
            'overdue_invoices' => $invoices->where('status', 'overdue')->count(),
            'ewa_outstanding' => Decimal::sum($ewa->map(fn (EwaBill $b) => Support::ewaBalance($b))),
            'ledger_balance' => $ledger->isEmpty() ? 0 : $ledger->last()['balance'],
        ];

        return DataFrame::make($this->columns(), [$row], ['title' => 'Tenant profile — '.$tenant->name]);
    }
}
