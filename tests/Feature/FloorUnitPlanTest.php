<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Floor;
use App\Models\LeaseContract;
use App\Models\PropertyUnit;
use App\Models\Tenant;
use App\Models\User;
use App\Services\FloorUnitPlanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * floors.total_no_of_units used to be a note nobody kept: you could type 4 and
 * the floor stayed empty, and nothing stopped a fifth unit being added to it.
 * It is now a promise — say 4 and four units exist — which means both
 * directions of a change have to be handled, and the downward one destroys
 * records, so it is never taken on the number alone.
 */
class FloorUnitPlanTest extends TestCase
{
    use RefreshDatabase;

    private function building(array $overrides = []): Building
    {
        return Building::create(array_merge([
            'property_name' => 'Marina Pearl 1',
            'property_code' => 'MP1',
        ], $overrides));
    }

    private function floorWithUnits(Building $building, int $count, int $declared = null): Floor
    {
        $floor = Floor::create([
            'building_id'       => $building->id,
            'floor_name'        => 'Floor 7',
            'floor_code'        => 'FL7',
            'total_no_of_units' => $declared ?? $count,
        ]);

        for ($i = 1; $i <= $count; $i++) {
            PropertyUnit::create([
                'building_id'   => $building->id,
                'floor_id'      => $floor->id,
                'unit_name'     => 'MP1 - 7'.$i,
                'property_name' => $building->property_name,
                'property_code' => $building->property_code,
            ]);
        }

        return $floor->fresh();
    }

    private function letUnit(PropertyUnit $unit): LeaseContract
    {
        $tenant = Tenant::create(['name' => 'Golden Dune Interiors', 'tenant_type' => 'company']);

        return LeaseContract::create([
            'unit_id'            => $unit->id,
            'tenant_id'          => $tenant->id,
            'tenant_name'        => $tenant->name,
            'date'               => now()->subMonth()->toDateString(),
            'lease_agreement_no' => 'LA-'.$unit->id,
            'lease_start_date'   => now()->subMonth()->toDateString(),
            'lease_end_date'     => now()->addYear()->toDateString(),
            'vat_enabled'        => false,
        ]);
    }

    // ── Creating a floor ────────────────────────────────────────────────

    public function test_adding_a_floor_creates_the_units_it_declares(): void
    {
        $building = $this->building();

        $this->post(route('buildings.floors.store', $building), [
            'floor_name'        => 'Floor 7',
            'floor_code'        => 'FL7',
            'total_no_of_units' => 4,
        ])->assertRedirect();

        $floor = Floor::where('building_id', $building->id)->firstOrFail();

        $this->assertSame(4, $floor->units()->count());
    }

    public function test_created_units_carry_the_building_down_with_them(): void
    {
        $building = $this->building(['type_of_ownership' => 'Owned', 'city' => 'Manama']);

        $this->post(route('buildings.floors.store', $building), [
            'floor_name'        => 'Floor 7',
            'total_no_of_units' => 2,
        ]);

        $unit = PropertyUnit::where('building_id', $building->id)->firstOrFail();

        $this->assertSame('Marina Pearl 1', $unit->property_name);
        $this->assertSame('MP1', $unit->property_code);
        $this->assertSame('Manama', $unit->city);
    }

    public function test_unit_names_follow_the_building_code_and_floor_number(): void
    {
        $building = $this->building();

        $this->post(route('buildings.floors.store', $building), [
            'floor_name'        => 'Floor 7',
            'floor_code'        => 'FL7',
            'total_no_of_units' => 3,
        ]);

        $names = PropertyUnit::orderBy('unit_name')->pluck('unit_name')->all();

        $this->assertSame(['MP1 - 71', 'MP1 - 72', 'MP1 - 73'], $names);
    }

    public function test_a_floor_with_no_number_in_its_name_falls_back_to_a_letter(): void
    {
        $building = $this->building();

        $this->post(route('buildings.floors.store', $building), [
            'floor_name'        => 'Ground Floor',
            'total_no_of_units' => 2,
        ]);

        $this->assertSame(
            ['MP1 - G1', 'MP1 - G2'],
            PropertyUnit::orderBy('unit_name')->pluck('unit_name')->all(),
        );
    }

    public function test_a_name_already_in_the_building_is_stepped_over(): void
    {
        $building = $this->building();
        PropertyUnit::create([
            'building_id'   => $building->id,
            'unit_name'     => 'MP1 - 71',
            'property_name' => $building->property_name,
            'property_code' => 'MP1',
        ]);

        $this->post(route('buildings.floors.store', $building), [
            'floor_name'        => 'Floor 7',
            'total_no_of_units' => 2,
        ]);

        $floor = Floor::firstOrFail();

        $this->assertSame(2, $floor->units()->count());
        $this->assertSame(
            ['MP1 - 72', 'MP1 - 73'],
            $floor->units()->orderBy('unit_name')->pluck('unit_name')->all(),
        );
    }

    public function test_a_floor_without_a_count_creates_nothing(): void
    {
        $building = $this->building();

        $this->post(route('buildings.floors.store', $building), ['floor_name' => 'Floor 7']);

        $this->assertSame(0, PropertyUnit::count());
        $this->assertSame(1, Floor::count());
    }

    public function test_the_count_is_capped_at_what_a_person_could_have_meant(): void
    {
        $building = $this->building();

        $this->post(route('buildings.floors.store', $building), [
            'floor_name'        => 'Floor 7',
            'total_no_of_units' => FloorUnitPlanner::MAX_UNITS + 1,
        ])->assertSessionHasErrors('total_no_of_units');

        $this->assertSame(0, Floor::count());
    }

    public function test_a_duplicate_floor_name_is_a_field_error_not_a_crash(): void
    {
        // floors has unique(building_id, floor_name).
        $building = $this->building();
        $this->floorWithUnits($building, 1);

        $this->post(route('buildings.floors.store', $building), [
            'floor_name'        => 'Floor 7',
            'total_no_of_units' => 2,
        ])->assertSessionHasErrors('floor_name');

        $this->assertSame(1, Floor::count());
    }

    public function test_the_same_floor_name_is_free_in_another_building(): void
    {
        $this->floorWithUnits($this->building(), 1);
        $other = $this->building(['property_name' => 'Marina Pearl 2', 'property_code' => 'MP2']);

        $this->post(route('buildings.floors.store', $other), [
            'floor_name'        => 'Floor 7',
            'total_no_of_units' => 1,
        ])->assertSessionDoesntHaveErrors('floor_name');

        $this->assertSame(2, Floor::count());
    }

    public function test_a_floor_keeps_its_own_name_on_save(): void
    {
        // The unique rule has to ignore the row being edited, or no floor
        // could ever be saved without renaming it first.
        $building = $this->building();
        $floor    = $this->floorWithUnits($building, 2);

        $this->put(route('floors.update', $floor), [
            'floor_name'        => 'Floor 7',
            'floor_code'        => 'FL07',
            'total_no_of_units' => 2,
        ])->assertSessionDoesntHaveErrors('floor_name');

        $this->assertSame('FL07', $floor->fresh()->floor_code);
    }

    // ── Raising the count ───────────────────────────────────────────────

    public function test_raising_the_count_creates_only_the_missing_units(): void
    {
        $building = $this->building();
        $floor    = $this->floorWithUnits($building, 2);

        $this->put(route('floors.update', $floor), [
            'floor_name'        => 'Floor 7',
            'total_no_of_units' => 5,
        ])->assertRedirect();

        $this->assertSame(5, $floor->units()->count());
        // The two that were there are untouched, not replaced.
        $this->assertSame(2, $floor->units()->whereIn('unit_name', ['MP1 - 71', 'MP1 - 72'])->count());
    }

    public function test_leaving_the_count_alone_changes_no_units(): void
    {
        $building = $this->building();
        $floor    = $this->floorWithUnits($building, 3);

        $this->put(route('floors.update', $floor), [
            'floor_name'        => 'Seventh Floor',
            'total_no_of_units' => 3,
        ])->assertRedirect();

        $this->assertSame(3, $floor->units()->count());
        $this->assertSame('Seventh Floor', $floor->fresh()->floor_name);
    }

    // ── Lowering the count ──────────────────────────────────────────────

    public function test_lowering_the_count_without_choosing_units_is_refused(): void
    {
        $building = $this->building();
        $floor    = $this->floorWithUnits($building, 4);

        $this->put(route('floors.update', $floor), [
            'floor_name'        => 'Floor 7',
            'total_no_of_units' => 2,
        ])->assertSessionHasErrors('remove_unit_ids');

        $this->assertSame(4, $floor->units()->count());
        $this->assertSame(4, $floor->fresh()->total_no_of_units);
    }

    public function test_lowering_the_count_removes_exactly_the_units_chosen(): void
    {
        $building = $this->building();
        $floor    = $this->floorWithUnits($building, 4);
        $doomed   = $floor->units()->orderBy('unit_name')->take(2)->pluck('id')->all();

        $this->put(route('floors.update', $floor), [
            'floor_name'        => 'Floor 7',
            'total_no_of_units' => 2,
            'remove_unit_ids'   => $doomed,
        ])->assertRedirect();

        $this->assertSame(2, $floor->units()->count());
        $this->assertSame(2, $floor->fresh()->total_no_of_units);
        $this->assertSame(0, PropertyUnit::whereIn('id', $doomed)->count());
        $this->assertSame(
            ['MP1 - 73', 'MP1 - 74'],
            $floor->units()->orderBy('unit_name')->pluck('unit_name')->all(),
        );
    }

    public function test_choosing_the_wrong_number_of_units_is_refused(): void
    {
        $building = $this->building();
        $floor    = $this->floorWithUnits($building, 4);

        $this->put(route('floors.update', $floor), [
            'floor_name'        => 'Floor 7',
            'total_no_of_units' => 2,
            'remove_unit_ids'   => [$floor->units()->value('id')],
        ])->assertSessionHasErrors('remove_unit_ids');

        $this->assertSame(4, $floor->units()->count());
    }

    public function test_a_let_unit_cannot_be_removed(): void
    {
        $building = $this->building();
        $floor    = $this->floorWithUnits($building, 3);
        $let      = $floor->units()->orderBy('unit_name')->first();
        $this->letUnit($let);

        $this->put(route('floors.update', $floor), [
            'floor_name'        => 'Floor 7',
            'total_no_of_units' => 2,
            'remove_unit_ids'   => [$let->id],
        ])->assertSessionHasErrors('remove_unit_ids');

        $this->assertSame(3, $floor->units()->count());
        $this->assertDatabaseHas('property_units', ['id' => $let->id]);
    }

    public function test_one_floors_form_cannot_remove_another_floors_units(): void
    {
        $building = $this->building();
        $floor    = $this->floorWithUnits($building, 3);

        $other = Floor::create([
            'building_id' => $building->id,
            'floor_name'  => 'Floor 8',
        ]);
        $stranger = PropertyUnit::create([
            'building_id'   => $building->id,
            'floor_id'      => $other->id,
            'unit_name'     => 'MP1 - 81',
            'property_name' => $building->property_name,
            'property_code' => 'MP1',
        ]);

        $this->put(route('floors.update', $floor), [
            'floor_name'        => 'Floor 7',
            'total_no_of_units' => 2,
            'remove_unit_ids'   => [$stranger->id],
        ])->assertSessionHasErrors('remove_unit_ids');

        $this->assertDatabaseHas('property_units', ['id' => $stranger->id]);
    }

    public function test_a_role_that_cannot_delete_cannot_lower_the_count(): void
    {
        // RestrictDestructiveActions only guards the DELETE method, so without
        // this check a non-admin could destroy units through a PUT to a floor.
        $this->actingAs(User::factory()->user()->create());

        $building = $this->building();
        $floor    = $this->floorWithUnits($building, 3);

        $this->put(route('floors.update', $floor), [
            'floor_name'        => 'Floor 7',
            'total_no_of_units' => 1,
            'remove_unit_ids'   => $floor->units()->take(2)->pluck('id')->all(),
        ])->assertSessionHasErrors('total_no_of_units');

        $this->assertSame(3, $floor->units()->count());
    }

    public function test_units_cannot_be_removed_when_the_count_is_not_dropping(): void
    {
        $building = $this->building();
        $floor    = $this->floorWithUnits($building, 3);

        $this->put(route('floors.update', $floor), [
            'floor_name'        => 'Floor 7',
            'total_no_of_units' => 3,
            'remove_unit_ids'   => [$floor->units()->value('id')],
        ])->assertSessionHasErrors('remove_unit_ids');

        $this->assertSame(3, $floor->units()->count());
    }

    // ── The cap, from the unit side ─────────────────────────────────────

    public function test_a_full_floor_refuses_another_unit(): void
    {
        $building = $this->building();
        $floor    = $this->floorWithUnits($building, 2);

        $this->post(route('property-units.store'), [
            'property_name' => $building->property_name,
            'property_code' => 'MP1',
            'unit_name'     => 'MP1 - 7X',
            'building_id'   => $building->id,
            'floor_id'      => $floor->id,
        ])->assertSessionHasErrors('floor_id');

        $this->assertSame(2, $floor->units()->count());
    }

    public function test_a_floor_below_its_count_still_accepts_a_unit(): void
    {
        $building = $this->building();
        $floor    = $this->floorWithUnits($building, 2, 4);

        $this->post(route('property-units.store'), [
            'property_name' => $building->property_name,
            'property_code' => 'MP1',
            'unit_name'     => 'MP1 - 7X',
            'building_id'   => $building->id,
            'floor_id'      => $floor->id,
        ])->assertSessionDoesntHaveErrors('floor_id');

        $this->assertSame(3, $floor->units()->count());
    }

    public function test_a_floor_that_declares_nothing_is_uncapped(): void
    {
        // Every floor imported without a count has to keep working.
        $building = $this->building();
        $floor    = Floor::create(['building_id' => $building->id, 'floor_name' => 'Floor 9']);

        $this->post(route('property-units.store'), [
            'property_name' => $building->property_name,
            'property_code' => 'MP1',
            'unit_name'     => 'MP1 - 91',
            'building_id'   => $building->id,
            'floor_id'      => $floor->id,
        ])->assertSessionDoesntHaveErrors('floor_id');

        $this->assertSame(1, $floor->units()->count());
    }

    public function test_editing_a_unit_in_place_does_not_count_it_against_the_floor(): void
    {
        $building = $this->building();
        $floor    = $this->floorWithUnits($building, 2);
        $unit     = $floor->units()->orderBy('unit_name')->first();

        $this->put(route('property-units.update', $unit), [
            'property_name' => $building->property_name,
            'property_code' => 'MP1',
            'unit_name'     => 'MP1 - 71 renamed',
            'building_id'   => $building->id,
            'floor_id'      => $floor->id,
        ])->assertSessionDoesntHaveErrors('floor_id');

        $this->assertSame('MP1 - 71 renamed', $unit->fresh()->unit_name);
    }

    public function test_moving_a_unit_onto_a_full_floor_is_refused(): void
    {
        $building = $this->building();
        $full     = $this->floorWithUnits($building, 2);
        $spare    = Floor::create(['building_id' => $building->id, 'floor_name' => 'Floor 9']);
        $unit     = PropertyUnit::create([
            'building_id'   => $building->id,
            'floor_id'      => $spare->id,
            'unit_name'     => 'MP1 - 91',
            'property_name' => $building->property_name,
            'property_code' => 'MP1',
        ]);

        $this->put(route('property-units.update', $unit), [
            'property_name' => $building->property_name,
            'property_code' => 'MP1',
            'unit_name'     => 'MP1 - 91',
            'building_id'   => $building->id,
            'floor_id'      => $full->id,
        ])->assertSessionHasErrors('floor_id');

        $this->assertSame($spare->id, $unit->fresh()->floor_id);
    }

    // ── The form that does the choosing ─────────────────────────────────

    public function test_the_edit_form_lists_the_floors_units_with_their_state(): void
    {
        $building = $this->building();
        $floor    = $this->floorWithUnits($building, 3);
        $this->letUnit($floor->units()->orderBy('unit_name')->first());

        $response = $this->get(route('floors.edit', $floor));

        $response->assertStatus(200);
        $response->assertSee('name="remove_unit_ids[]"', false);
        $response->assertSee('MP1 - 72');
        $response->assertSee('Golden Dune Interiors');
        // The let unit's box is the disabled one.
        $response->assertSee('Vacant');
    }

    public function test_the_edit_form_locks_the_box_of_a_let_unit(): void
    {
        $building = $this->building();
        $floor    = $this->floorWithUnits($building, 2);
        $let      = $floor->units()->orderBy('unit_name')->first();
        $this->letUnit($let);

        $html = $this->get(route('floors.edit', $floor))->assertStatus(200)->getContent();

        $box = $this->checkboxFor($html, $let->id);
        $this->assertStringContainsString('disabled', $box);

        $vacant = $floor->units()->orderBy('unit_name')->get()->last();
        $this->assertStringNotContainsString('disabled', $this->checkboxFor($html, $vacant->id));
    }

    public function test_the_add_floor_page_renders(): void
    {
        // Regression: this page threw "Route [floors.index] not defined" on
        // every request — the resource is shallow(), so the floors listing is
        // buildings.floors.index. Nothing covered the page, so nothing caught it.
        $building = $this->building();

        $this->get(route('buildings.floors.create', $building))
            ->assertStatus(200)
            ->assertSee('name="total_no_of_units"', false);
    }

    public function test_the_add_floor_page_says_the_units_will_be_created(): void
    {
        $this->get(route('buildings.floors.create', $this->building()))
            ->assertSee('The units are created for you when you save', false);
    }

    /** The one <input> whose id names this unit, whitespace and all. */
    private function checkboxFor(string $html, int $unitId): string
    {
        $this->assertSame(1, preg_match(
            '/<input\\b[^>]*id="removeUnit'.$unitId.'"[^>]*>/s', $html, $m,
        ), "No removal checkbox rendered for unit {$unitId}.");

        return $m[0];
    }
}
