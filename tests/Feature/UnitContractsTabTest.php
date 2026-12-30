<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\LeaseContract;
use App\Models\PropertyUnit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The unit page lists that unit's contracts, not the whole building's. */
class UnitContractsTabTest extends TestCase
{
    use RefreshDatabase;

    private function unit(string $name, string $code = 'MBT'): PropertyUnit
    {
        $building = Building::firstOrCreate(['property_code' => $code], ['property_name' => "Tower {$code}"]);

        return PropertyUnit::create(['building_id' => $building->id, 'property_name' => "Tower {$code}", 'property_code' => $code, 'unit_name' => $name]);
    }

    private function lease(string $no, array $overrides): void
    {
        LeaseContract::create(array_merge([
            'date' => '2026-01-01', 'lease_agreement_no' => $no, 'tenant_name' => 'Tenant '.$no,
            'property_code' => 'MBT', 'property_name' => 'Tower MBT',
            'lease_start_date' => '2026-01-01', 'lease_end_date' => '2026-12-31',
        ], $overrides));
    }

    public function test_only_this_units_contracts_are_listed_with_their_numbers(): void
    {
        $unit  = $this->unit('13');
        $other = $this->unit('14');
        $this->lease('LA-LINKED', ['unit_id' => $unit->id, 'unit' => '13']);
        $this->lease('LA-BYNAME', ['unit_id' => null, 'unit' => '13']);
        $this->lease('LA-NEIGHBOUR', ['unit_id' => $other->id, 'unit' => '14']);
        $this->lease('LA-ELSEWHERE', ['unit_id' => null, 'unit' => '13', 'property_code' => 'OTH', 'property_name' => 'Tower OTH']);
        // The link wins over the name typed on the contract.
        $this->lease('LA-MISNAMED', ['unit_id' => $other->id, 'unit' => '13']);

        $this->get(route('property-units.show', $unit))
            ->assertOk()
            ->assertViewHas('contracts', fn ($c) => $c->pluck('lease_agreement_no')->sort()->values()->all() === ['LA-BYNAME', 'LA-LINKED'])
            ->assertSee('LA-LINKED')->assertSee('LA-BYNAME')->assertDontSee('LA-NEIGHBOUR');
    }

    public function test_a_unit_without_contracts_says_so(): void
    {
        $unit = $this->unit('13');
        $this->lease('LA-NEIGHBOUR', ['unit_id' => $this->unit('14')->id, 'unit' => '14']);

        $this->get(route('property-units.show', $unit))->assertOk()->assertSee('No contracts found')->assertDontSee('LA-NEIGHBOUR');
    }
}
