<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\Models\Building;
use App\Models\User;
use App\Support\Occupancy;

class PortfolioOccupancyDataset extends RealEstateDataset
{
    public function key(): string
    {
        return 'portfolio.occupancy_by_building';
    }

    public function title(): string
    {
        return 'Occupancy by building';
    }

    public function description(): string
    {
        return 'Occupancy per building today, highest first: units, occupied, vacant and occupancy %. '
            .'Ideal for a bar chart or ranking; use portfolio.units for unit-level detail.';
    }

    public function columns(): array
    {
        return [
            Column::integer('building_id', 'Building ID'),
            Column::string('building', 'Building'),
            Column::integer('units', 'Units'),
            Column::integer('occupied_units', 'Occupied'),
            Column::integer('vacant_units', 'Vacant'),
            Column::percent('occupancy_pct', 'Occupancy'),
        ];
    }

    public function dependsOn(): array
    {
        return ['buildings', 'property_units', 'lease_contracts'];
    }

    public function calculation(): ?string
    {
        return 'Occupied = units with a lease contract in force today (started, not yet ended). Occupancy % = occupied ÷ units × 100, one decimal; 0 when a building has no units.';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        $rows = Building::withCount(['units', 'occupiedUnits'])->orderBy('property_name')->get()
            ->map(fn (Building $b) => [
                'building_id' => $b->id,
                'building' => $b->property_name,
                'units' => $b->units_count,
                'occupied_units' => $b->occupied_units_count,
                'vacant_units' => max(0, $b->units_count - $b->occupied_units_count),
                'occupancy_pct' => Occupancy::rate($b->occupied_units_count, $b->units_count),
            ])
            ->sortByDesc('occupancy_pct')
            ->values();

        return DataFrame::make($this->columns(), $rows);
    }
}
