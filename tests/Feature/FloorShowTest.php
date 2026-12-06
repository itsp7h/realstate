<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Floor;
use App\Models\LeaseContract;
use App\Models\PropertyUnit;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Clicking a floor used to land on the edit form, because the floors resource
 * was registered ->except(['show']) and the row had nowhere else to point.
 * "What is on this floor?" was being answered with a form for renaming it.
 */
class FloorShowTest extends TestCase
{
    use RefreshDatabase;

    private Building $building;
    private Floor $floor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->building = Building::create([
            'property_name' => 'Marina Pearl 1',
            'property_code' => 'MP1',
        ]);

        $this->floor = Floor::create([
            'building_id'       => $this->building->id,
            'floor_name'        => 'Floor 2',
            'floor_code'        => 'FL2',
            'block_name'        => 'Block 1',
            'total_no_of_units' => 3,
        ]);
    }

    private function unit(string $name, ?float $rent = null): PropertyUnit
    {
        return PropertyUnit::create([
            'building_id'    => $this->building->id,
            'floor_id'       => $this->floor->id,
            'unit_name'      => $name,
            'property_name'  => $this->building->property_name,
            'property_code'  => 'MP1',
            'rent_per_month' => $rent,
        ]);
    }

    private function let(PropertyUnit $unit, string $tenantName): void
    {
        $tenant = Tenant::create(['name' => $tenantName, 'tenant_type' => 'company']);

        LeaseContract::create([
            'unit_id'            => $unit->id,
            'tenant_id'          => $tenant->id,
            'tenant_name'        => $tenantName,
            'date'               => now()->subMonth()->toDateString(),
            'lease_agreement_no' => 'LA-'.$unit->id,
            'lease_start_date'   => now()->subMonth()->toDateString(),
            'lease_end_date'     => now()->addYear()->toDateString(),
            'vat_enabled'        => false,
        ]);
    }

    public function test_the_floor_page_lists_the_units_on_it(): void
    {
        $this->unit('MP1 - 21');
        $this->unit('MP1 - 22');

        $this->get(route('floors.show', $this->floor))
            ->assertStatus(200)
            ->assertViewIs('floors.show')
            ->assertSee('MP1 - 21')
            ->assertSee('MP1 - 22');
    }

    public function test_the_floor_page_does_not_list_another_floors_units(): void
    {
        $this->unit('MP1 - 21');

        $other = Floor::create(['building_id' => $this->building->id, 'floor_name' => 'Floor 3']);
        PropertyUnit::create([
            'building_id'   => $this->building->id,
            'floor_id'      => $other->id,
            'unit_name'     => 'MP1 - 31',
            'property_name' => $this->building->property_name,
            'property_code' => 'MP1',
        ]);

        $this->get(route('floors.show', $this->floor))
            ->assertSee('MP1 - 21')
            ->assertDontSee('MP1 - 31');
    }

    public function test_the_floor_page_names_the_tenant_and_marks_the_vacancies(): void
    {
        $this->let($this->unit('MP1 - 21', 450), 'Golden Dune Interiors');
        $this->unit('MP1 - 22');

        $response = $this->get(route('floors.show', $this->floor));

        $response->assertSee('Golden Dune Interiors');
        $response->assertSee('Occupied');
        $response->assertSee('Vacant');
    }

    public function test_the_floor_page_counts_let_vacant_and_rent(): void
    {
        $this->let($this->unit('MP1 - 21', 450.500), 'Golden Dune Interiors');
        $this->let($this->unit('MP1 - 22', 300.000), 'Blue Reef Engineering');
        $this->unit('MP1 - 23', 999.000); // vacant, so it earns nothing

        $response = $this->get(route('floors.show', $this->floor));

        $response->assertViewHas('stats', function (array $stats) {
            return $stats['units'] === 3
                && $stats['let'] === 2
                && $stats['vacant'] === 1
                && $stats['occupancy'] === 67
                && abs($stats['rent'] - 750.5) < 0.001;
        });

        // Rent is what the floor actually earns, not what it could.
        $response->assertSee('750.500');
    }

    public function test_the_floor_page_flags_units_the_declared_count_is_missing(): void
    {
        $this->unit('MP1 - 21');

        $this->get(route('floors.show', $this->floor))
            ->assertSee('of 3 this floor is set to')
            ->assertSee('2 missing');
    }

    public function test_a_floor_with_no_units_points_at_the_count(): void
    {
        $this->get(route('floors.show', $this->floor))
            ->assertSee('No units on this floor yet')
            ->assertSee('Set the unit count');
    }

    // ── Where the rows actually go ──────────────────────────────────────

    public function test_the_buildings_floors_tab_links_rows_to_the_floor_page(): void
    {
        $this->get(route('buildings.show', $this->building).'?tab=floors')
            ->assertStatus(200)
            ->assertSee('data-href="'.route('floors.show', $this->floor).'"', false);
    }

    public function test_the_global_floors_list_links_rows_to_the_floor_page(): void
    {
        $this->get(route('floors.global'))
            ->assertStatus(200)
            ->assertSee('data-href="'.route('floors.show', $this->floor).'"', false);
    }

    public function test_the_buildings_own_floors_list_links_rows_to_the_floor_page(): void
    {
        $this->get(route('buildings.floors.index', $this->building))
            ->assertStatus(200)
            ->assertSee('data-href="'.route('floors.show', $this->floor).'"', false);
    }

    public function test_the_mobile_floors_list_links_rows_to_the_floor_page(): void
    {
        // The phone list had the same problem as the table: tapping a floor
        // opened the building it is in.
        $this->get(route('floors.global'))
            ->assertSee('href="'.route('floors.show', $this->floor).'" class="m-row-card', false);
    }

    public function test_the_units_on_the_floor_page_link_to_their_own_page(): void
    {
        $unit = $this->unit('MP1 - 21');

        $this->get(route('floors.show', $this->floor))
            ->assertSee('data-href="'.route('property-units.show', $unit).'"', false);
    }
}
