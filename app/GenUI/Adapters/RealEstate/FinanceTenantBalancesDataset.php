<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\User;
use App\Services\TenantLedgerService;

class FinanceTenantBalancesDataset extends RealEstateDataset
{
    public function __construct(private TenantLedgerService $ledger) {}

    public function key(): string
    {
        return 'finance.tenant_balances';
    }

    public function title(): string
    {
        return 'Tenant financial summary';
    }

    public function description(): string
    {
        return 'One row per tenant for a period (default: 1 Jan this year to today): opening balance brought forward, amount billed in the period '
            .'(rent + EWA + notes), amount received, and net closing balance — the Financial Summary report. Tenants with no balance and no activity are omitted.';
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
        return [
            Column::integer('tenant_id', 'Tenant ID'),
            Column::string('tenant_code', 'Code'),
            Column::string('tenant', 'Tenant'),
            Column::money('opening_balance', 'Opening balance'),
            Column::money('billed', 'Billed in period'),
            Column::money('received', 'Received in period'),
            Column::money('closing_balance', 'Net balance'),
        ];
    }

    public function dependsOn(): array
    {
        return ['invoices', 'payments', 'invoice_notes', 'ewa_bills', 'ewa_payments', 'lease_contracts', 'tenants'];
    }

    public function calculation(): ?string
    {
        return 'Opening = everything billed (invoice incl. VAT, EWA tenant portion) before date_from − payments before date_from + debit notes − credit notes before date_from. '
            .'Billed = invoices + EWA + net notes dated in the period; received = invoice and EWA payments in the period. Net = opening + billed − received.';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        [$from, $to] = $this->period($params);

        $rows = $this->ledger->buildFinancialSummaryReport($from, $to)->map(fn (array $r) => [
            'tenant_id' => $r['tenant']->id,
            'tenant_code' => $r['tenant']->tenant_code,
            'tenant' => $r['tenant']->name,
            'opening_balance' => $r['opening_balance'],
            'billed' => $r['period_amount'],
            'received' => $r['period_received'],
            'closing_balance' => $r['net_balance'],
        ]);

        return DataFrame::make($this->columns(), $rows, ['period' => self::periodMeta($from, $to), 'currency' => 'BHD']);
    }
}
