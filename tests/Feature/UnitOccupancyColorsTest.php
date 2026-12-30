<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\LeaseContract;
use App\Models\PropertyUnit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** On the units list, occupied reads green and vacant reads red. */
class UnitOccupancyColorsTest extends TestCase
{
    use RefreshDatabase;

    private function unit(): PropertyUnit
    {
        $building = Building::create(['property_name' => 'Marina Bay Tower', 'property_code' => 'MBT']);

        return PropertyUnit::create(['building_id' => $building->id, 'property_name' => 'Marina Bay Tower', 'property_code' => 'MBT', 'unit_name' => 'Flat 1']);
    }

    public function test_a_vacant_unit_is_red(): void
    {
        $this->unit();
        $html = $this->get(route('property-units.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/badge badge-red"[^>]*>\s*<i[^>]*><\/i>Vacant/', $html);
        $this->assertStringContainsString('status-badge overdue">Vacant', $html);
    }

    public function test_an_occupied_unit_is_green(): void
    {
        LeaseContract::create([
            'date' => today(), 'lease_agreement_no' => 'LA-1', 'tenant_name' => 'Yousif Kanoo', 'unit_id' => $this->unit()->id,
            'lease_start_date' => today()->subMonth(), 'lease_end_date' => today()->addYear(),
        ]);
        $html = $this->get(route('property-units.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/badge badge-green"[^>]*>\s*<i[^>]*><\/i>Occupied/', $html);
        $this->assertStringContainsString('status-badge active">Occupied', $html);
    }
}
