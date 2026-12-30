<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\PropertyUnit;
use App\Models\User;

class PortfolioUnitsDataset extends RealEstateDataset
{
    public function key(): string
    {
        return 'portfolio.units';
    }

    public function title(): string
    {
        return 'Units';
    }

    public function description(): string
    {
        return 'One row per unit: building, floor, unit name, type, condition, areas, listed rent, occupied/vacant status today, '
            .'and the current tenant, lease and contract rent when occupied. Filter by building_id, floor_id, status, unit_type.';
    }

    public function params(): ObjectNode
    {
        return S::obj([
            'building_id' => self::idParam('Only units in this building.'),
            'floor_id' => self::idParam('Only units on this floor.'),
            'status' => S::enum(['occupied', 'vacant'])->nullable()->describe('Occupied = a lease in force today.'),
            'unit_type' => S::str(100)->nullable()->describe('Exact unit type, e.g. "Flat", "Office", "Shop".'),
            'limit' => self::limitParam(1000),
        ]);
    }

    public function exampleParams(): array
    {
        return ['building_id' => 1, 'status' => 'vacant'];
    }

    public function columns(): array
    {
        return [
            Column::integer('unit_id', 'Unit ID'),
            Column::integer('building_id', 'Building ID'),
            Column::string('building', 'Building'),
            Column::string('floor', 'Floor'),
            Column::string('unit', 'Unit'),
            Column::string('unit_type', 'Type'),
            Column::string('unit_condition', 'Condition'),
            Column::string('view', 'View'),
            Column::decimal('area_inside', 'Internal area', 2),
            Column::decimal('area_terrace', 'Terrace area', 2),
            Column::string('area_unit', 'Area unit'),
            Column::money('listed_rent', 'Listed rent / month', 'BHD', 3, 'Asking rent recorded on the unit, not what a tenant pays.'),
            Column::string('status', 'Status'),
            Column::integer('tenant_id', 'Tenant ID'),
            Column::string('tenant', 'Current tenant'),
            Column::string('lease_no', 'Lease no.'),
            Column::date('lease_end', 'Lease ends'),
            Column::money('contract_rent', 'Contract rent / month', 'BHD', 3, 'rent_per_month on the lease in force.'),
        ];
    }

    public function dependsOn(): array
    {
        return ['property_units', 'buildings', 'floors', 'lease_contracts', 'tenants'];
    }

    public function calculation(): ?string
    {
        return 'Status is "occupied" when a lease contract on the unit has started and not ended today, otherwise "vacant". '
            .'listed_rent is the unit record\'s asking rent; contract_rent is the rent on that lease.';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        $limit = $this->limit($params, 1000);

        $q = PropertyUnit::query()
            ->with(['building:id,property_name', 'floor:id,floor_name', 'activeContract.tenant:id,name'])
            ->when($params['building_id'] ?? null, fn ($q, $v) => $q->where('building_id', $v))
            ->when($params['floor_id'] ?? null, fn ($q, $v) => $q->where('floor_id', $v))
            ->when($params['unit_type'] ?? null, fn ($q, $v) => $q->where('unit_type', $v))
            ->when(($params['status'] ?? null) === 'occupied', fn ($q) => $q->whereHas('activeContract'))
            ->when(($params['status'] ?? null) === 'vacant', fn ($q) => $q->whereDoesntHave('activeContract'))
            ->orderBy('building_id')->orderBy('floor_id')->orderBy('unit_name');

        $total = (clone $q)->count();

        $rows = $q->limit($limit)->get()->map(function (PropertyUnit $u) {
            $lease = $u->activeContract;

            return [
                'unit_id' => $u->id,
                'building_id' => $u->building_id,
                'building' => $u->building?->property_name ?? $u->property_name,
                'floor' => $u->floor?->floor_name,
                'unit' => $u->unit_name,
                'unit_type' => $u->unit_type,
                'unit_condition' => $u->unit_condition,
                'view' => $u->view,
                'area_inside' => $u->area_inside,
                'area_terrace' => $u->area_terrace,
                'area_unit' => $u->area_unit,
                'listed_rent' => $u->rent_per_month,
                'status' => $lease ? 'occupied' : 'vacant',
                'tenant_id' => $lease?->tenant_id,
                'tenant' => $lease ? ($lease->tenant?->name ?? $lease->tenant_name) : null,
                'lease_no' => $lease?->lease_agreement_no,
                'lease_end' => $lease?->current_end_date,
                'contract_rent' => $lease?->rent_per_month,
            ];
        });

        return DataFrame::make($this->columns(), $rows, ['total_matching' => $total, 'truncated' => $total > $limit]);
    }
}
