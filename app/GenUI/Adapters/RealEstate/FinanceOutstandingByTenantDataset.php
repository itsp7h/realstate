<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\User;
use App\Services\TenantLedgerService;

class FinanceOutstandingByTenantDataset extends RealEstateDataset
{
    public function __construct(private TenantLedgerService $ledger) {}

    public function key(): string
    {
        return 'finance.outstanding_by_tenant';
    }

    public function title(): string
    {
        return 'Outstanding by tenant';
    }

    public function description(): string
    {
        return 'One row per tenant who owes something: total pending (rent invoices + EWA tenant share + general notes) and the split into '
            .'under 60 / 60–120 / over 120 days buckets — the Group Outstanding Ageing report. Sorted by pending, largest first. '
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
            'date_to' => self::dateParam('Only bills dated on/before this date, and the ageing "as of" date (default: today).'),
            'limit' => self::limitParam(1000),
        ]);
    }

    public function columns(): array
    {
        return [
            Column::integer('tenant_id', 'Tenant ID'),
            Column::string('tenant_code', 'Code'),
            Column::string('tenant', 'Tenant'),
            Column::money('pending', 'Pending'),
            Column::money('lt60', 'Under 60 days'),
            Column::money('b60_120', '60–120 days'),
            Column::money('gt120', 'Over 120 days'),
        ];
    }

    public function dependsOn(): array
    {
        return ['invoices', 'payments', 'invoice_notes', 'ewa_bills', 'ewa_payments', 'lease_contracts', 'tenants'];
    }

    public function calculation(): ?string
    {
        return (new FinanceReceivablesAgingDataset($this->ledger))->calculation()
            .' A tenant can appear with a negative pending figure when credit notes exceed what is owed.';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        [$from, $to] = $this->period($params, self::HISTORY_START);

        $rows = $this->ledger->buildGroupOutstanding($from, $to)
            ->sortByDesc('pending')
            ->take($this->limit($params, 1000))
            ->map(fn (array $g) => [
                'tenant_id' => $g['tenant']->id,
                'tenant_code' => $g['tenant']->tenant_code,
                'tenant' => $g['tenant']->name,
                'pending' => $g['pending'],
                'lt60' => $g['lt60'],
                'b60_120' => $g['b60_120'],
                'gt120' => $g['gt120'],
            ])->values();

        return DataFrame::make($this->columns(), $rows, [
            'period' => self::periodMeta($from, $to),
            'as_of_date' => $to->format('Y-m-d'),
            'currency' => 'BHD',
        ]);
    }
}
