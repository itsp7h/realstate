<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\MaintenanceRequest;
use App\Models\User;
use App\Support\MaintenanceBoard;
use Illuminate\Support\Carbon;

class MaintenanceRequestsDataset extends RealEstateDataset
{
    public const STATUSES = ['open', 'waiting_supervisor', 'waiting_approval', 'approved', 'in_progress', 'completed', 'cancelled'];

    public function key(): string
    {
        return 'maintenance.requests';
    }

    public function title(): string
    {
        return 'Maintenance requests';
    }

    public function description(): string
    {
        return 'Maintenance requests (newest first): job order, request date, status, stage (Needs attention | In progress | Closed), building, unit, tenant, '
            .'apartment status, approved cost and age in days. There is NO priority field — use age_days / is_stale as the urgency signal. '
            .'Filter by status, stage, building_id, date range (request date), open_only.';
    }

    public function area(): string
    {
        return 'maintenance';
    }

    public function params(): ObjectNode
    {
        return S::obj([
            'status' => S::enum(self::STATUSES)->nullable(),
            'stage' => S::enum(array_keys(MaintenanceBoard::COLUMNS))->nullable()->describe('attention | progress | closed (board columns).'),
            'building_id' => self::idParam('Only this building.'),
            'date_from' => self::dateParam('Request date from (default: no lower bound).'),
            'date_to' => self::dateParam('Request date to (default: no upper bound).'),
            'open_only' => S::bool()->nullable()->describe('Exclude completed and cancelled requests.'),
            'limit' => self::limitParam(1000),
        ]);
    }

    public function exampleParams(): array
    {
        return ['open_only' => true];
    }

    public function columns(): array
    {
        return [
            Column::integer('request_id', 'ID'),
            Column::string('job_order', 'Job order'),
            Column::date('date', 'Date'),
            Column::date('request_date', 'Requested'),
            Column::string('month', 'Month', 'YYYY-MM of the request'),
            Column::string('status', 'Status key'),
            Column::string('status_label', 'Status'),
            Column::string('stage', 'Stage'),
            Column::integer('building_id', 'Building ID'),
            Column::string('building', 'Building'),
            Column::string('unit', 'Unit'),
            Column::string('tenant', 'Tenant'),
            Column::string('apartment_status', 'Apartment', 'occupied | vacant | furnished | other'),
            Column::boolean('dept_head_approved', 'Dept. head approved'),
            Column::money('approved_cost', 'Approved cost', 'BHD', 3, 'Selected quotation amount; empty if none selected.'),
            Column::integer('age_days', 'Age', 'Days since the request was raised (open requests only).', 'days'),
            Column::boolean('is_stale', 'Stale', 'Open for more than 14 days.'),
        ];
    }

    public function dependsOn(): array
    {
        return ['maintenance_requests', 'buildings', 'property_units'];
    }

    public function calculation(): ?string
    {
        return 'Age = days from request date (or date when absent) to today, for requests not completed/cancelled; stale when over 14 days — same as the maintenance board. '
            .'Approved cost counts toward the P&L only once the department head has approved.';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        $limit = $this->limit($params, 1000);
        $closed = MaintenanceBoard::COLUMNS['closed']['statuses'];

        $q = MaintenanceRequest::query()->with(['building:id,property_name', 'unit:id,unit_name'])
            ->when($params['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($params['stage'] ?? null, fn ($q, $v) => $q->whereIn('status', MaintenanceBoard::COLUMNS[$v]['statuses']))
            ->when($params['building_id'] ?? null, fn ($q, $v) => $q->where('building_id', $v))
            ->when($params['date_from'] ?? null, fn ($q, $v) => $q->whereDate('date', '>=', $v))
            ->when($params['date_to'] ?? null, fn ($q, $v) => $q->whereDate('date', '<=', $v))
            ->when(! empty($params['open_only']), fn ($q) => $q->whereNotIn('status', $closed))
            ->orderByDesc('date')->orderByDesc('id');
        $total = (clone $q)->count();

        $today = Carbon::today();
        $stageOf = [];
        foreach (MaintenanceBoard::COLUMNS as $col) {
            foreach ($col['statuses'] as $s) {
                $stageOf[$s] = $col['label'];
            }
        }

        $rows = $q->limit($limit)->get()->map(function (MaintenanceRequest $r) use ($today, $closed, $stageOf) {
            $raised = $r->request_date ?: $r->date;
            $open = ! in_array($r->status, $closed, true);
            $age = $open && $raised ? (int) $raised->diffInDays($today) : null;

            return [
                'request_id' => $r->id,
                'job_order' => $r->job_order,
                'date' => $r->date,
                'request_date' => $r->request_date,
                'month' => $raised?->format('Y-m'),
                'status' => $r->status,
                'status_label' => $r->status_label,
                'stage' => $stageOf[$r->status] ?? null,
                'building_id' => $r->building_id,
                'building' => $r->building?->property_name ?? $r->property,
                'unit' => $r->unit?->unit_name ?? $r->flat,
                'tenant' => $r->tenant,
                'apartment_status' => $r->apartment_status,
                'dept_head_approved' => filled($r->approved_dept_head),
                'approved_cost' => $r->selected_quotation ? $r->{'quotation_'.$r->selected_quotation} : null,
                'age_days' => $age,
                'is_stale' => $age !== null && $age > MaintenanceBoard::STALE_DAYS,
            ];
        });

        return DataFrame::make($this->columns(), $rows, ['total_matching' => $total, 'truncated' => $total > $limit, 'as_of_date' => $today->format('Y-m-d')]);
    }
}
