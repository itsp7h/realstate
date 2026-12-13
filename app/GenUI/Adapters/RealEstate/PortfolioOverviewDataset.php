<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Data\Decimal;
use App\Models\Building;
use App\Models\Floor;
use App\Models\PropertyUnit;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Occupancy;
use Illuminate\Support\Carbon;

class PortfolioOverviewDataset extends RealEstateDataset
{
    public function key(): string
    {
        return 'portfolio.overview';
    }

    public function title(): string
    {
        return 'Portfolio overview';
    }

    public function description(): string
    {
        return 'One row of headline portfolio KPIs as of today: buildings, floors, units, occupied/vacant units, occupancy %, '
            .'leases in force, tenants, leases ending within 30 days, and contracted monthly/annual rent. Use for KPI tiles.';
    }

    public function columns(): array
    {
        return [
            Column::integer('buildings', 'Buildings'),
            Column::integer('floors', 'Floors'),
            Column::integer('units', 'Units'),
            Column::integer('occupied_units', 'Occupied units'),
            Column::integer('vacant_units', 'Vacant units'),
            Column::percent('occupancy_pct', 'Occupancy'),
            Column::integer('active_leases', 'Leases in force'),
            Column::integer('tenants', 'Tenants on file'),
            Column::integer('tenants_with_active_lease', 'Tenants with a lease in force'),
            Column::integer('leases_expiring_30d', 'Leases ending within 30 days'),
            Column::money('contracted_monthly_rent', 'Contracted monthly rent'),
            Column::money('contracted_annual_rent', 'Contracted annual rent'),
        ];
    }

    public function dependsOn(): array
    {
        return ['buildings', 'floors', 'property_units', 'lease_contracts', 'tenants'];
    }

    public function calculation(): ?string
    {
        return 'A unit is occupied when a lease contract on it has started and not yet ended today (same rule as the dashboard). '
            .'Contracted rent is the sum of rent_per_month on every lease in force today (annual = × 12); it is contracted, not billed or collected.';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        $today = Carbon::today();
        $units = PropertyUnit::count();
        $occupied = PropertyUnit::whereHas('activeContract')->count();

        $active = Support::activeLeases()->get(['id', 'tenant_id', 'rent_per_month', 'lease_end_date']);
        $monthly = Decimal::sum($active->pluck('rent_per_month'));

        $expiring = $active->filter(fn ($l) => $l->lease_end_date && $l->lease_end_date->lte($today->copy()->addDays(30)))->count();

        return DataFrame::make($this->columns(), [[
            'buildings' => Building::count(),
            'floors' => Floor::count(),
            'units' => $units,
            'occupied_units' => $occupied,
            'vacant_units' => max(0, $units - $occupied),
            'occupancy_pct' => Occupancy::rate($occupied, $units),
            'active_leases' => $active->count(),
            'tenants' => Tenant::count(),
            'tenants_with_active_lease' => $active->pluck('tenant_id')->filter()->unique()->count(),
            'leases_expiring_30d' => $expiring,
            'contracted_monthly_rent' => $monthly,
            'contracted_annual_rent' => Decimal::mul($monthly, 12),
        ]], ['as_of_date' => $today->format('Y-m-d')]);
    }
}
