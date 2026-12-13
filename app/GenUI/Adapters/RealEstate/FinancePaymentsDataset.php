<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\EwaPayment;
use App\Models\Payment;
use App\Models\User;

class FinancePaymentsDataset extends RealEstateDataset
{
    public const METHODS = ['cash', 'bank_transfer', 'cheque', 'online_card'];

    public function key(): string
    {
        return 'finance.payments';
    }

    public function title(): string
    {
        return 'Payments received';
    }

    public function description(): string
    {
        return 'Payments received (newest first), against invoices and EWA bills: payment no., date, method, reference/cheque, the bill it settles, tenant, building and amount. '
            .'Filter by date range (default: 1 Jan this year to today), source (invoice | ewa), method, tenant_id, building_id.';
    }

    public function area(): string
    {
        return 'accounting';
    }

    public function params(): ObjectNode
    {
        return S::obj([
            'date_from' => self::dateParam('Payment date from (default: 1 January this year).'),
            'date_to' => self::dateParam('Payment date to (default: today).'),
            'source' => S::enum(['invoice', 'ewa'])->nullable()->describe('Only invoice payments or only EWA bill payments.'),
            'method' => S::enum(self::METHODS)->nullable(),
            'tenant_id' => self::idParam('Only this tenant.'),
            'building_id' => self::idParam('Only this building (matched by property name on the bill).'),
            'limit' => self::limitParam(2000),
        ]);
    }

    public function columns(): array
    {
        return [
            Column::string('payment_number', 'Payment no.'),
            Column::date('payment_date', 'Date'),
            Column::string('month', 'Month', 'YYYY-MM'),
            Column::string('source', 'Source', 'invoice | ewa'),
            Column::string('method', 'Method', 'cash | bank_transfer | cheque | online_card'),
            Column::string('reference', 'Reference'),
            Column::string('cheque_number', 'Cheque no.'),
            Column::string('bill_reference', 'Invoice / bill no.'),
            Column::string('invoice_type', 'Invoice type', 'rent | utilities | other; empty for EWA'),
            Column::integer('tenant_id', 'Tenant ID'),
            Column::string('tenant', 'Tenant'),
            Column::string('building', 'Building'),
            Column::money('amount', 'Amount'),
        ];
    }

    public function dependsOn(): array
    {
        return ['payments', 'ewa_payments', 'invoices', 'ewa_bills', 'lease_contracts', 'tenants', 'buildings'];
    }

    public function calculation(): ?string
    {
        return 'Each recorded payment once, at its payment date. EWA payments are linked to a tenant through the bill\'s lease contract.';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        [$from, $to] = $this->period($params);
        $limit = $this->limit($params, 2000);
        $source = $params['source'] ?? null;
        $buildingName = ! empty($params['building_id']) ? (self::building($params['building_id'])?->property_name ?? "\0") : null;
        $tenantId = $params['tenant_id'] ?? null;
        $method = $params['method'] ?? null;

        $rows = collect();

        if ($source !== 'ewa') {
            $rows = $rows->concat(Payment::query()
                ->with('invoice:id,invoice_number,type,tenant_id,tenant_name,property_name')
                ->whereDate('payment_date', '>=', $from->toDateString())->whereDate('payment_date', '<=', $to->toDateString())
                ->when($method, fn ($q, $v) => $q->where('method', $v))
                ->when($tenantId, fn ($q, $v) => $q->whereHas('invoice', fn ($i) => $i->where('tenant_id', $v)))
                ->when($buildingName !== null, fn ($q) => $q->whereHas('invoice', fn ($i) => $i->where('property_name', $buildingName)))
                ->get()
                ->map(fn (Payment $p) => [
                    'payment_number' => $p->payment_number,
                    'payment_date' => $p->payment_date,
                    'month' => $p->payment_date?->format('Y-m'),
                    'source' => 'invoice',
                    'method' => $p->method,
                    'reference' => $p->reference,
                    'cheque_number' => $p->cheque_number,
                    'bill_reference' => $p->invoice?->invoice_number,
                    'invoice_type' => $p->invoice?->type,
                    'tenant_id' => $p->invoice?->tenant_id,
                    'tenant' => $p->invoice?->tenant_name,
                    'building' => $p->invoice?->property_name,
                    'amount' => $p->amount,
                    '_sort' => ($p->payment_date?->format('Y-m-d') ?? '').'|'.$p->payment_number,
                ]));
        }

        if ($source !== 'invoice') {
            $rows = $rows->concat(EwaPayment::query()
                ->with(['ewaBill:id,bill_number,lease_contract_id,tenant_name,property_name', 'ewaBill.leaseContract:id,tenant_id'])
                ->whereDate('payment_date', '>=', $from->toDateString())->whereDate('payment_date', '<=', $to->toDateString())
                ->when($method, fn ($q, $v) => $q->where('method', $v))
                ->when($tenantId, fn ($q, $v) => $q->whereHas('ewaBill.leaseContract', fn ($l) => $l->where('tenant_id', $v)))
                ->when($buildingName !== null, fn ($q) => $q->whereHas('ewaBill', fn ($b) => $b->where('property_name', $buildingName)))
                ->get()
                ->map(fn (EwaPayment $p) => [
                    'payment_number' => $p->payment_number,
                    'payment_date' => $p->payment_date,
                    'month' => $p->payment_date?->format('Y-m'),
                    'source' => 'ewa',
                    'method' => $p->method,
                    'reference' => $p->reference,
                    'cheque_number' => $p->cheque_number,
                    'bill_reference' => $p->ewaBill?->bill_number,
                    'invoice_type' => null,
                    'tenant_id' => $p->ewaBill?->leaseContract?->tenant_id,
                    'tenant' => $p->ewaBill?->tenant_name,
                    'building' => $p->ewaBill?->property_name,
                    'amount' => $p->amount,
                    '_sort' => ($p->payment_date?->format('Y-m-d') ?? '').'|'.$p->payment_number,
                ]));
        }

        $total = $rows->count();
        $rows = $rows->sortByDesc('_sort')->take($limit)->values();

        return DataFrame::make($this->columns(), $rows, [
            'period' => self::periodMeta($from, $to),
            'total_matching' => $total,
            'truncated' => $total > $limit,
            'currency' => 'BHD',
        ]);
    }
}
