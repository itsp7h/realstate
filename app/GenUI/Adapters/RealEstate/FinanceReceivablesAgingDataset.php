<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Data\Decimal;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\User;
use App\Services\TenantLedgerService;

class FinanceReceivablesAgingDataset extends RealEstateDataset
{
    public const BUCKETS = [
        'lt60' => 'Under 60 days',
        'b60_120' => '60–120 days',
        'gt120' => 'Over 120 days',
    ];

    public function __construct(private TenantLedgerService $ledger) {}

    public function key(): string
    {
        return 'finance.receivables_aging';
    }

    public function title(): string
    {
        return 'Receivables ageing';
    }

    public function description(): string
    {
        return 'Outstanding receivables (rent invoices + tenant share of EWA bills + general credit/debit notes) split into ageing buckets, one ROW per bucket: '
            .'under 60 days, 60–120 days, over 120 days, with amount, number of tenants and share of the total. Same basis as the Group Ageing report. '
            .'Default: all bills ever issued, aged as of today.';
    }

    public function area(): string
    {
        return 'reports';
    }

    public function params(): ObjectNode
    {
        return S::obj([
            'date_from' => self::dateParam('Only bills dated on/after this date (default: all history).'),
            'date_to' => self::dateParam('Only bills dated on/before this date, and the "as of" date for ageing (default: today).'),
        ]);
    }

    public function columns(): array
    {
        return [
            Column::string('bucket', 'Bucket key', 'lt60 | b60_120 | gt120'),
            Column::string('bucket_label', 'Age'),
            Column::money('amount', 'Outstanding'),
            Column::integer('tenant_count', 'Tenants'),
            Column::percent('share_pct', 'Share of total'),
            Column::integer('sort_order', 'Order'),
        ];
    }

    public function dependsOn(): array
    {
        return ['invoices', 'payments', 'invoice_notes', 'ewa_bills', 'ewa_payments', 'lease_contracts', 'tenants'];
    }

    public function calculation(): ?string
    {
        return 'Per bill, the amount still owed: invoices = total incl. VAT − all payments − credit notes + debit notes (age counted from the invoice date, invoices have no due date); '
            .'EWA bills = tenant portion − EWA payments (age from the bill\'s due date); general tenant notes as their own items. '
            .'Balances reflect every payment recorded to date, even after date_to; date_to only limits which bills count and the ageing reference.';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        [$from, $to] = $this->period($params, self::HISTORY_START);
        $groups = $this->ledger->buildGroupOutstanding($from, $to);

        $total = Decimal::sum($groups->pluck('pending'));
        $rows = [];
        $n = 0;
        foreach (self::BUCKETS as $key => $label) {
            $amount = Decimal::sum($groups->pluck($key));
            $share = Decimal::div(Decimal::mul($amount, 100), $total);
            $rows[] = [
                'bucket' => $key,
                'bucket_label' => $label,
                'amount' => $amount,
                'tenant_count' => $groups->filter(fn ($g) => abs($g[$key]) > 0.0005)->count(),
                'share_pct' => $share ?? 0,
                'sort_order' => ++$n,
            ];
        }

        return DataFrame::make($this->columns(), $rows, [
            'period' => self::periodMeta($from, $to),
            'as_of_date' => $to->format('Y-m-d'),
            'total_outstanding' => Decimal::of($total, 3),
            'currency' => 'BHD',
        ]);
    }
}
