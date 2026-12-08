<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Data\Decimal;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\User;
use App\Services\VatReturnService;
use Illuminate\Support\Carbon;

class FinanceVatReturnDataset extends RealEstateDataset
{
    public function __construct(private VatReturnService $vat) {}

    public function key(): string
    {
        return 'finance.vat_return';
    }

    public function title(): string
    {
        return 'VAT return schedule';
    }

    public function description(): string
    {
        return 'Invoice-level VAT schedule for a date range (default: the current calendar quarter to date), optionally one building: every invoice and EWA bill with '
            .'customer, description, taxable amount, VAT, total and tax code (S = standard-rated, EXM-S = exempt) — the NBR VAT Return report.';
    }

    public function area(): string
    {
        return 'reports';
    }

    public function params(): ObjectNode
    {
        return S::obj([
            'date_from' => self::dateParam('Start date (default: first day of the current quarter).'),
            'date_to' => self::dateParam('End date (default: today).'),
            'building_id' => self::idParam('Only this building (matched by property name).'),
        ]);
    }

    public function columns(): array
    {
        return [
            Column::string('building', 'Building'),
            Column::date('invoice_date', 'Invoice date'),
            Column::date('date_of_supply', 'Date of supply'),
            Column::string('reference', 'Reference'),
            Column::string('customer', 'Customer'),
            Column::string('description', 'Description'),
            Column::money('taxable_amount', 'Taxable amount'),
            Column::money('vat_amount', 'VAT'),
            Column::money('total_incl_vat', 'Total incl. VAT'),
            Column::string('tax_code', 'Tax code', 'S | EXM-S'),
            Column::string('document_type', 'Document', 'invoice | ewa_bill'),
        ];
    }

    public function dependsOn(): array
    {
        return ['invoices', 'ewa_bills', 'buildings'];
    }

    public function calculation(): ?string
    {
        return 'Invoices by invoice date: taxable = amount excl. VAT, VAT = recorded VAT amount, code S when the invoice VAT rate > 0 else EXM-S. '
            .'EWA bills by reading date at their tenant portion, always exempt (EXM-S, no VAT). All invoice statuses are included, cancelled too.';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        [$from, $to] = $this->period($params);
        if (empty($params['date_from'])) {
            $from = Carbon::today()->firstOfQuarter()->startOfDay();
        }

        $rows = $this->vat->build($from, $to, $params['building_id'] ?? null);

        $out = $rows->map(fn (array $r) => [
            'building' => $r['building_name'],
            'invoice_date' => $r['invoice_date'],
            'date_of_supply' => $r['date_of_supply'],
            'reference' => $r['reference'],
            'customer' => $r['customer_name'],
            'description' => $r['description'],
            'taxable_amount' => $r['taxable_amount'],
            'vat_amount' => $r['vat_amount'],
            'total_incl_vat' => $r['total_incl_vat'],
            'tax_code' => $r['tax_code'],
            'document_type' => str_starts_with((string) $r['description'], 'EWA — ') ? 'ewa_bill' : 'invoice',
        ]);

        $totals = $this->vat->totals($rows);

        return DataFrame::make($this->columns(), $out, [
            'period' => self::periodMeta($from, $to),
            'currency' => 'BHD',
            'totals' => array_map(fn ($v) => Decimal::of($v, 3), $totals),
        ]);
    }
}
