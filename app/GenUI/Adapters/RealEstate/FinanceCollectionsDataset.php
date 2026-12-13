<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\User;
use App\Services\CollectionReportService;

class FinanceCollectionsDataset extends RealEstateDataset
{
    public function __construct(private CollectionReportService $collections) {}

    public function key(): string
    {
        return 'finance.collections';
    }

    public function title(): string
    {
        return 'Collections';
    }

    public function description(): string
    {
        return 'Every receipt (invoice payments and EWA payments) in a date range (default: 1 Jan this year to today), oldest first: receipt no., date, '
            .'cheque no./date, tenant, particulars, source (invoice | ewa) and amount — the Collection Report. Aggregate by month or tenant with transforms.';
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
            Column::string('receipt_no', 'Receipt no.'),
            Column::date('date', 'Date'),
            Column::string('month', 'Month', 'YYYY-MM of the receipt date'),
            Column::string('cheque_number', 'Cheque no.'),
            Column::date('cheque_date', 'Cheque date'),
            Column::string('tenant', 'Tenant'),
            Column::string('particulars', 'Particulars'),
            Column::string('source', 'Source', 'invoice | ewa'),
            Column::money('amount', 'Amount'),
        ];
    }

    public function dependsOn(): array
    {
        return ['payments', 'ewa_payments', 'invoices', 'ewa_bills', 'lease_contracts', 'tenants'];
    }

    public function calculation(): ?string
    {
        return 'Cash received by payment date. "invoice" receipts are payments against any invoice type (rent, utilities, other), labelled "Rent — Inv …" in the report; '
            .'"ewa" receipts are payments against EWA bills.';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        [$from, $to] = $this->period($params);
        $rows = $this->collections->build($from, $to)->map(fn (array $r) => [
            'receipt_no' => $r['receipt_no'],
            'date' => $r['date'],
            'month' => $r['date']?->format('Y-m'),
            'cheque_number' => $r['cheque_number'],
            'cheque_date' => $r['cheque_date'],
            'tenant' => $r['tenant_name'],
            'particulars' => $r['particulars'],
            'source' => str_starts_with($r['particulars'], 'EWA') ? 'ewa' : 'invoice',
            'amount' => $r['amount'],
        ]);

        return DataFrame::make($this->columns(), $rows, ['period' => self::periodMeta($from, $to), 'currency' => 'BHD']);
    }
}
