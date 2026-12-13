<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\Invoice;
use App\Models\User;

class FinanceInvoicesDataset extends RealEstateDataset
{
    public const STATUSES = ['draft', 'issued', 'partially_paid', 'paid', 'overdue', 'cancelled'];

    public const TYPES = ['rent', 'utilities', 'other'];

    public function key(): string
    {
        return 'finance.invoices';
    }

    public function title(): string
    {
        return 'Invoices';
    }

    public function description(): string
    {
        return 'Invoices (newest first) with tenant, building, unit, type, status, amount excl. VAT, VAT, total, paid, credit/debit notes and balance due. '
            .'Filter by status, type, date range (invoice date), tenant_id, building_id, open_only. Default range: 1 Jan this year to today.';
    }

    public function area(): string
    {
        return 'accounting';
    }

    public function params(): ObjectNode
    {
        return S::obj([
            'status' => S::enum(self::STATUSES)->nullable(),
            'type' => S::enum(self::TYPES)->nullable(),
            'date_from' => self::dateParam('Invoice date from (default: 1 January this year).'),
            'date_to' => self::dateParam('Invoice date to (default: today).'),
            'tenant_id' => self::idParam('Only this tenant.'),
            'building_id' => self::idParam('Only this building (matched by property name on the invoice).'),
            'open_only' => S::bool()->nullable()->describe('Only issued, partially paid or overdue invoices (what the invoices page counts as outstanding).'),
            'limit' => self::limitParam(1000),
        ]);
    }

    public function exampleParams(): array
    {
        return ['status' => 'overdue'];
    }

    public function columns(): array
    {
        return [
            Column::integer('invoice_id', 'Invoice ID'),
            Column::string('invoice_number', 'Invoice no.'),
            Column::date('invoice_date', 'Date'),
            Column::string('month', 'Month', 'YYYY-MM of the invoice date'),
            Column::integer('tenant_id', 'Tenant ID'),
            Column::string('tenant', 'Tenant'),
            Column::string('tenant_code', 'Tenant code'),
            Column::string('building', 'Building'),
            Column::string('unit', 'Unit'),
            Column::string('type', 'Type', 'rent | utilities | other'),
            Column::string('status', 'Status'),
            Column::money('amount', 'Amount excl. VAT'),
            Column::decimal('vat_rate', 'VAT rate %', 2),
            Column::money('vat_amount', 'VAT'),
            Column::money('total', 'Total incl. VAT'),
            Column::money('paid', 'Paid'),
            Column::money('credit_notes', 'Credit notes'),
            Column::money('debit_notes', 'Debit notes'),
            Column::money('balance_due', 'Balance due'),
        ];
    }

    public function dependsOn(): array
    {
        return ['invoices', 'payments', 'invoice_notes', 'buildings', 'tenants'];
    }

    public function calculation(): ?string
    {
        return 'Balance due = total incl. VAT − payments − credit notes + debit notes, computed for every status (a cancelled invoice still shows its arithmetic balance). '
            .'Status is the stored invoice status; "overdue" is set by the reminder job, not derived from age.';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        [$from, $to] = $this->period($params);
        $limit = $this->limit($params, 1000);

        $q = Support::invoicesWithTotals()
            ->whereDate('invoice_date', '>=', $from->toDateString())
            ->whereDate('invoice_date', '<=', $to->toDateString())
            ->when($params['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($params['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($params['tenant_id'] ?? null, fn ($q, $v) => $q->where('tenant_id', $v))
            ->when(! empty($params['open_only']), fn ($q) => $q->whereIn('status', ['issued', 'partially_paid', 'overdue']));
        if (! empty($params['building_id'])) {
            $q->where('property_name', self::building($params['building_id'])?->property_name ?? "\0");
        }

        $q->orderByDesc('invoice_date')->orderByDesc('id');
        $total = (clone $q)->count();

        $rows = $q->limit($limit)->get()->map(fn (Invoice $i) => [
            'invoice_id' => $i->id,
            'invoice_number' => $i->invoice_number,
            'invoice_date' => $i->invoice_date,
            'month' => $i->invoice_date?->format('Y-m'),
            'tenant_id' => $i->tenant_id,
            'tenant' => $i->tenant_name,
            'tenant_code' => $i->tenant_code,
            'building' => $i->property_name,
            'unit' => $i->unit,
            'type' => $i->type,
            'status' => $i->status,
            'amount' => $i->amount,
            'vat_rate' => $i->vat_rate,
            'vat_amount' => $i->vat_amount,
            'total' => Support::invoiceTotal($i),
            'paid' => $i->payments_sum ?? 0,
            'credit_notes' => $i->credit_sum ?? 0,
            'debit_notes' => $i->debit_sum ?? 0,
            'balance_due' => Support::invoiceBalance($i),
        ]);

        return DataFrame::make($this->columns(), $rows, [
            'period' => self::periodMeta($from, $to),
            'total_matching' => $total,
            'truncated' => $total > $limit,
            'currency' => 'BHD',
        ]);
    }
}
