<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Data\Decimal;
use App\Models\Building;
use App\Models\User;
use App\Support\Occupancy;

class PortfolioBuildingsDataset extends RealEstateDataset
{
    public function key(): string
    {
        return 'portfolio.buildings';
    }

    public function title(): string
    {
        return 'Buildings';
    }

    public function description(): string
    {
        return 'One row per building: name, code, type, ownership, location, floors, units, occupied/vacant units, occupancy %, '
            .'leases in force and contracted monthly/annual rent. Use for building comparisons and portfolio tables.';
    }

    public function columns(): array
    {
        return [
            Column::integer('building_id', 'Building ID'),
            Column::string('building', 'Building'),
            Column::string('code', 'Code'),
            Column::string('property_type', 'Property type'),
            Column::string('ownership', 'Type of ownership'),
            Column::string('area', 'Area'),
            Column::string('city', 'City'),
            Column::integer('floors', 'Floors'),
            Column::integer('units', 'Units'),
            Column::integer('occupied_units', 'Occupied'),
            Column::integer('vacant_units', 'Vacant'),
            Column::percent('occupancy_pct', 'Occupancy'),
            Column::integer('active_leases', 'Leases in force'),
            Column::money('contracted_monthly_rent', 'Contracted monthly rent'),
            Column::money('contracted_annual_rent', 'Contracted annual rent'),
            Column::integer('image_count', 'Photos'),
        ];
    }

    public function dependsOn(): array
    {
        return ['buildings', 'floors', 'property_units', 'lease_contracts', 'building_images'];
    }

    public function calculation(): ?string
    {
        return 'Units and occupancy come from the unit records (occupied = a lease in force today on the unit). Contracted rent sums rent_per_month '
            .'of leases in force, attributed to a building through the lease\'s unit, or by property code/name for imported leases without a unit link.';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        $buildings = Building::withCount(['floors', 'units', 'occupiedUnits', 'images'])
            ->orderBy('property_name')->get();

        $leases = Support::activeLeases()->with('propertyUnit:id,building_id')
            ->get(['id', 'unit_id', 'property_code', 'property_name', 'rent_per_month']);

        $byBuilding = [];
        foreach ($leases as $lease) {
            $bid = Support::leaseBuildingId($lease, $buildings);
            if ($bid === null) {
                continue;
            }
            $byBuilding[$bid]['count'] = ($byBuilding[$bid]['count'] ?? 0) + 1;
            $byBuilding[$bid]['rent'] = Decimal::add($byBuilding[$bid]['rent'] ?? '0', $lease->rent_per_month ?? 0);
        }

        $rows = $buildings->map(function (Building $b) use ($byBuilding) {
            $rent = $byBuilding[$b->id]['rent'] ?? '0';

            return [
                'building_id' => $b->id,
                'building' => $b->property_name,
                'code' => $b->property_code,
                'property_type' => $b->property_type,
                'ownership' => $b->type_of_ownership,
                'area' => $b->area,
                'city' => $b->city,
                'floors' => $b->floors_count,
                'units' => $b->units_count,
                'occupied_units' => $b->occupied_units_count,
                'vacant_units' => max(0, $b->units_count - $b->occupied_units_count),
                'occupancy_pct' => Occupancy::rate($b->occupied_units_count, $b->units_count),
                'active_leases' => $byBuilding[$b->id]['count'] ?? 0,
                'contracted_monthly_rent' => $rent,
                'contracted_annual_rent' => Decimal::mul($rent, 12),
                'image_count' => $b->images_count,
            ];
        });

        return DataFrame::make($this->columns(), $rows);
    }
}
