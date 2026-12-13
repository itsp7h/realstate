<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\Tenant;
use App\Models\User;
use App\Services\RentScheduleService;
use Illuminate\Support\Carbon;

class FinanceRentScheduleDataset extends RealEstateDataset
{
    public function __construct(private RentScheduleService $schedule) {}

    public function key(): string
    {
        return 'finance.rent_schedule';
    }

    public function title(): string
    {
        return 'Rent schedule';
    }

    public function description(): string
    {
        return 'Month-by-month rent schedule for one tenant (tenant_id required) across their leases, up to the current month: expected rent, '
            .'invoiced, paid, remaining, and status (not_invoiced | unpaid | partial | paid) — the Rent Schedule report.';
    }

    public function area(): string
    {
        return 'reports';
    }

    public function params(): ObjectNode
    {
        return S::obj([
            'tenant_id' => S::int(1)->describe('The tenant.'),
            'date_from' => self::dateParam('First month to include (default: the first leased month).'),
            'date_to' => self::dateParam('Last month to include (default and maximum: the current month).'),
        ], ['tenant_id']);
    }

    public function exampleParams(): array
    {
        return ['tenant_id' => 1];
    }

    public function columns(): array
    {
        return [
            Column::string('month', 'Month', 'YYYY-MM'),
            Column::string('month_label', 'Month name'),
            Column::money('expected', 'Expected rent'),
            Column::money('invoiced', 'Invoiced'),
            Column::money('paid', 'Paid'),
            Column::money('remaining', 'Remaining'),
            Column::string('status', 'Status', 'not_invoiced | unpaid | partial | paid'),
            Column::string('invoice_numbers', 'Invoices'),
        ];
    }

    public function dependsOn(): array
    {
        return ['lease_contracts', 'invoices', 'payments', 'invoice_notes', 'tenants'];
    }

    public function calculation(): ?string
    {
        return 'Expected = Σ rent_per_month of the tenant\'s leases covering the month (rent dates, else lease dates). Invoiced/paid/remaining come from the tenant\'s '
            .'rent-type invoices dated in that month (remaining is net of credit/debit notes). A month with no invoice shows the expected rent as remaining.';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        $tenant = Tenant::find($params['tenant_id'] ?? 0);
        $from = ! empty($params['date_from']) ? Carbon::parse($params['date_from']) : null;
        $to = ! empty($params['date_to']) ? Carbon::parse($params['date_to']) : null;
        if (! $tenant) {
            return DataFrame::make($this->columns(), [], ['not_found' => true]);
        }

        $rows = $this->schedule->build($tenant, $from, $to)->map(fn (array $r) => [
            'month' => $r['month']->format('Y-m'),
            'month_label' => $r['month']->format('M Y'),
            'expected' => $r['expected'],
            'invoiced' => $r['invoiced'],
            'paid' => $r['paid'],
            'remaining' => $r['remaining'],
            'status' => $r['status'],
            'invoice_numbers' => $r['invoices']->pluck('invoice_number')->implode(', '),
        ]);

        $meta = ['title' => 'Rent schedule — '.$tenant->name, 'currency' => 'BHD'];
        if ($rows->isNotEmpty()) {
            $meta['period'] = [
                'from' => $rows->first()['month'].'-01',
                'to' => Carbon::parse($rows->last()['month'].'-01')->endOfMonth()->format('Y-m-d'),
            ];
        }

        return DataFrame::make($this->columns(), $rows, $meta);
    }
}
