<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Data\Decimal;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantLedgerService;

class FinanceTenantLedgerDataset extends RealEstateDataset
{
    public function __construct(private TenantLedgerService $ledger) {}

    public function key(): string
    {
        return 'finance.tenant_ledger';
    }

    public function title(): string
    {
        return 'Tenant ledger';
    }

    public function description(): string
    {
        return 'Full transaction history for one tenant (tenant_id required), oldest first: rent invoices and EWA bills (debit), payments (credit), '
            .'credit/debit notes, each with the running balance after it — the Tenant Ledger report. Default range: all history to today.';
    }

    public function area(): string
    {
        return 'reports';
    }

    public function params(): ObjectNode
    {
        return S::obj([
            'tenant_id' => S::int(1)->describe('The tenant whose ledger to show.'),
            'date_from' => self::dateParam('Start date (default: all history). The running balance starts at zero here — there is no opening-balance row.'),
            'date_to' => self::dateParam('End date (default: today).'),
        ], ['tenant_id']);
    }

    public function exampleParams(): array
    {
        return ['tenant_id' => 1];
    }

    public function columns(): array
    {
        return [
            Column::date('date', 'Date'),
            Column::string('reference', 'Reference'),
            Column::string('description', 'Description'),
            Column::money('debit', 'Debit'),
            Column::money('credit', 'Credit'),
            Column::money('balance', 'Balance'),
        ];
    }

    public function dependsOn(): array
    {
        return ['invoices', 'payments', 'invoice_notes', 'ewa_bills', 'ewa_payments', 'lease_contracts', 'tenants'];
    }

    public function calculation(): ?string
    {
        return 'Debits: invoice total incl. VAT on its invoice date, EWA tenant portion on its reading date, debit notes. Credits: invoice and EWA payments on payment date, credit notes. '
            .'Balance = running Σ(debit − credit) from the first row; settled bills are kept (complete history).';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        $tenant = Tenant::find($params['tenant_id'] ?? 0);
        [$from, $to] = $this->period($params, self::HISTORY_START);
        if (! $tenant) {
            return DataFrame::make($this->columns(), [], ['not_found' => true, 'period' => self::periodMeta($from, $to)]);
        }

        $rows = $this->ledger->buildTransactionLedger($tenant, $from, $to)->map(fn (array $r) => [
            'date' => $r['date'],
            'reference' => $r['bill_ref'],
            'description' => $r['description'],
            'debit' => $r['debit'],
            'credit' => $r['credit'],
            'balance' => $r['balance'],
        ]);

        return DataFrame::make($this->columns(), $rows, [
            'period' => self::periodMeta($from, $to),
            'title' => 'Tenant ledger — '.$tenant->name,
            'tenant' => ['id' => $tenant->id, 'code' => $tenant->tenant_code, 'name' => $tenant->name],
            'closing_balance' => $rows->isEmpty() ? '0.000' : Decimal::of($rows->last()['balance'], 3),
            'currency' => 'BHD',
        ]);
    }
}
