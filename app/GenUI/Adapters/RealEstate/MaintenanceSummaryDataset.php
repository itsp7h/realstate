<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Data\Decimal;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\MaintenanceRequest;
use App\Models\User;
use App\Support\MaintenanceBoard;
use Illuminate\Support\Carbon;

class MaintenanceSummaryDataset extends RealEstateDataset
{
    public function key(): string
    {
        return 'maintenance.summary';
    }

    public function title(): string
    {
        return 'Maintenance summary by status';
    }

    public function description(): string
    {
        return 'One row per maintenance status (all seven, zero included) with its stage, request count, how many are stale (open > 14 days), '
            .'average age of open requests and approved cost. Optional building_id and request-date range. There is no priority field in the data.';
    }

    public function area(): string
    {
        return 'maintenance';
    }

    public function params(): ObjectNode
    {
        return S::obj([
            'building_id' => self::idParam('Only this building.'),
            'date_from' => self::dateParam('Request date from (default: no lower bound).'),
            'date_to' => self::dateParam('Request date to (default: no upper bound).'),
        ]);
    }

    public function columns(): array
    {
        return [
            Column::string('status', 'Status key'),
            Column::string('status_label', 'Status'),
            Column::string('stage', 'Stage'),
            Column::integer('requests', 'Requests'),
            Column::integer('stale', 'Stale (> 14 days)'),
            Column::decimal('avg_age_days', 'Average age (days)', 1, 'Open statuses only.', 'days'),
            Column::money('approved_cost', 'Approved cost', 'BHD', 3, 'Σ selected quotations.'),
            Column::integer('sort_order', 'Order'),
        ];
    }

    public function dependsOn(): array
    {
        return ['maintenance_requests'];
    }

    public function calculation(): ?string
    {
        return 'Counts of requests per status. Age = days since request date (or date) for statuses that are not completed/cancelled. '
            .'Approved cost sums the selected quotation of each request.';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        $today = Carbon::today();
        $closed = MaintenanceBoard::COLUMNS['closed']['statuses'];

        $all = MaintenanceRequest::query()
            ->when($params['building_id'] ?? null, fn ($q, $v) => $q->where('building_id', $v))
            ->when($params['date_from'] ?? null, fn ($q, $v) => $q->whereDate('date', '>=', $v))
            ->when($params['date_to'] ?? null, fn ($q, $v) => $q->whereDate('date', '<=', $v))
            ->get(['id', 'status', 'date', 'request_date', 'selected_quotation', 'quotation_1', 'quotation_2', 'quotation_3'])
            ->groupBy('status');

        $rows = [];
        $n = 0;
        foreach (MaintenanceBoard::COLUMNS as $col) {
            foreach ($col['statuses'] as $status) {
                $group = $all[$status] ?? collect();
                $open = ! in_array($status, $closed, true);
                $ages = $open ? $group->map(fn ($r) => ($r->request_date ?: $r->date)?->diffInDays($today))->filter(fn ($a) => $a !== null)->map(fn ($a) => (int) $a) : collect();
                $rows[] = [
                    'status' => $status,
                    'status_label' => (new MaintenanceRequest(['status' => $status]))->status_label,
                    'stage' => $col['label'],
                    'requests' => $group->count(),
                    'stale' => $ages->filter(fn ($a) => $a > MaintenanceBoard::STALE_DAYS)->count(),
                    'avg_age_days' => $ages->isEmpty() ? null : Decimal::div(Decimal::sum($ages), $ages->count()),
                    'approved_cost' => Decimal::sum($group->map(fn ($r) => $r->selected_quotation ? $r->{'quotation_'.$r->selected_quotation} : null)),
                    'sort_order' => ++$n,
                ];
            }
        }

        return DataFrame::make($this->columns(), $rows, ['as_of_date' => $today->format('Y-m-d')]);
    }
}
