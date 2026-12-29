<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\LeaseContract;
use App\Models\User;
use Illuminate\Support\Carbon;

class LeasingExpiriesDataset extends RealEstateDataset
{
    public function key(): string
    {
        return 'leasing.expiries';
    }

    public function title(): string
    {
        return 'Upcoming lease expiries';
    }

    public function description(): string
    {
        return 'Leases ending between today and today + within_days (default 90), soonest first, with tenant, building, unit, end date, '
            .'days_to_expiry, rent and whether the unit already has a follow-on lease. Use for renewal pipelines.';
    }

    public function params(): ObjectNode
    {
        return S::obj([
            'within_days' => S::int(1, 3650)->nullable()->describe('Look-ahead window in days (default 90).'),
            'building_id' => self::idParam('Only leases in this building.'),
        ]);
    }

    public function exampleParams(): array
    {
        return ['within_days' => 60];
    }

    public function columns(): array
    {
        return [
            Column::integer('lease_id', 'Lease ID'),
            Column::string('lease_no', 'Lease no.'),
            Column::integer('tenant_id', 'Tenant ID'),
            Column::string('tenant', 'Tenant'),
            Column::string('building', 'Building'),
            Column::string('unit', 'Unit'),
            Column::date('end_date', 'Ends'),
            Column::integer('days_to_expiry', 'Days left', null, 'days'),
            Column::money('rent_per_month', 'Rent / month'),
            Column::money('annual_rent', 'Annual rent'),
            Column::string('status', 'Status'),
            Column::boolean('renewed', 'Follow-on lease exists', 'Another lease on the same unit starts after this one ends.'),
            Column::boolean('renews_automatically', 'Renews automatically', 'True unless the lease has been terminated: it rolls over for another term at its end date.'),
            Column::date('terminated_on', 'Terminated on', 'Last day of a terminated lease; empty when it keeps renewing.'),
        ];
    }

    public function dependsOn(): array
    {
        return ['lease_contracts', 'tenants', 'property_units', 'buildings'];
    }

    public function calculation(): ?string
    {
        return 'Leases whose current term ends from today to today + within_days. Leases renew automatically unless terminated, so only rows with renews_automatically = false are actually ending. days_to_expiry counts calendar days from today. '
            .'"renewed" is true when the same unit (by unit link) has another lease starting after this end date.';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        $today = Carbon::today();
        $days = (int) ($params['within_days'] ?? 90);
        $until = $today->copy()->addDays($days);

        $q = LeaseContract::query()
            ->with(['tenant:id,name', 'propertyUnit:id,building_id,unit_name', 'propertyUnit.building:id,property_name'])
            ->whereDate('lease_end_date', '>=', $today->toDateString())
            ->whereDate('lease_end_date', '<=', $until->toDateString())
            ->orderBy('lease_end_date');

        if (! empty($params['building_id'])) {
            $building = self::building($params['building_id']);
            $building ? Support::leasesInBuilding($q, $building) : $q->whereRaw('1 = 0');
        }

        $leases = $q->get();

        $unitIds = $leases->pluck('unit_id')->filter()->unique();
        $later = $unitIds->isEmpty() ? collect() : LeaseContract::whereIn('unit_id', $unitIds)
            ->get(['id', 'unit_id', 'lease_start_date'])->groupBy('unit_id');

        $rows = $leases->map(function (LeaseContract $l) use ($today, $later) {
            $row = LeasingLeasesDataset::row($l, $today);
            $row['renewed'] = $l->unit_id !== null && ($later[$l->unit_id] ?? collect())
                ->contains(fn ($o) => $o->id !== $l->id && $o->lease_start_date && $o->lease_start_date->gt($l->lease_end_date));

            return $row;
        });

        return DataFrame::make($this->columns(), $rows, [
            'period' => self::periodMeta($today, $until),
            'title' => "Lease terms ending in the next {$days} days",
        ]);
    }
}
