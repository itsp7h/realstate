<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Invoice;
use App\Models\LeaseContract;
use App\Models\PropertyUnit;
use App\Models\Tenant;
use App\Services\RentScheduleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Every screen applies the renewal rule itself: nothing here runs
 * leases:auto-renew, and nothing here may change a stored end date.
 */
class LeaseRenewalReadTimeTest extends TestCase
{
    use RefreshDatabase;

    private Building $building;

    private PropertyUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-30 09:00:00');
        $this->building = Building::create(['property_name' => 'Marina Bay Tower', 'property_code' => 'MBT']);
        $this->unit     = $this->unit('Flat 1');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function unit(string $name): PropertyUnit
    {
        return PropertyUnit::create([
            'building_id' => $this->building->id, 'property_name' => 'Marina Bay Tower',
            'property_code' => 'MBT', 'unit_name' => $name,
        ]);
    }

    /** Ended 31 Mar 2026 and never saved as renewed. */
    private function lease(array $overrides = []): LeaseContract
    {
        $tenant = Tenant::create(['name' => 'Yousif Kanoo', 'tenant_type' => 'individual']);

        return LeaseContract::create(array_merge([
            'date' => '2025-04-01', 'lease_agreement_no' => 'LA-'.uniqid(),
            'tenant_id' => $tenant->id, 'tenant_name' => $tenant->name,
            'property_name' => 'Marina Bay Tower', 'property_code' => 'MBT',
            'unit_id' => $this->unit->id, 'unit' => 'Flat 1',
            'lease_start_date' => '2025-04-01', 'lease_end_date' => '2026-03-31',
            'rent_end_date' => '2026-03-31', 'rent_per_month' => 300,
        ], $overrides));
    }

    public function test_the_current_term_is_worked_out_without_saving(): void
    {
        $lease = $this->lease();

        $this->assertSame('2027-03-31', $lease->current_end_date->toDateString());
        $this->assertSame('2027-03-31', $lease->current_rent_end_date->toDateString());
        $this->assertSame(1, $lease->current_renewal_count);
        $this->assertSame('active', $lease->status);
        $this->assertSame('2026-03-31', $lease->fresh()->lease_end_date->toDateString());
    }

    public function test_the_building_tenants_tab_shows_the_tenant_as_active(): void
    {
        $this->lease();

        $this->get(route('buildings.show', $this->building).'?tab=tenants')
            ->assertOk()->assertSee('1 active')->assertDontSee('None active');
    }

    public function test_a_terminated_lease_does_not_count_as_active(): void
    {
        $this->lease()->terminate(Carbon::parse('2026-03-31'));

        $this->get(route('buildings.show', $this->building))->assertOk()->assertSee('No current tenants')->assertSee('Former tenants (1)')->assertSee('Terminated');
        $this->assertNull($this->unit->activeContract);
    }

    public function test_occupancy_and_tenant_relations_follow_the_rule(): void
    {
        $lease = $this->lease();

        $this->assertTrue($this->unit->activeContract->is($lease));
        $this->assertTrue($lease->tenant->activeLease->is($lease));
        $this->assertSame(1, $this->building->occupiedUnits()->count());
        $this->assertSame(1, PropertyUnit::has('activeContract')->count());
        $this->get(route('property-units.index', ['occupancy' => 'vacant']))->assertOk()->assertViewHas('units', fn ($u) => $u->total() === 0);
        $this->get(route('property-units.index', ['occupancy' => 'occupied']))->assertOk()->assertViewHas('units', fn ($u) => $u->total() === 1);
    }

    public function test_sql_and_php_agree_on_what_was_replaced(): void
    {
        $byId    = $this->lease();
        $this->lease(['unit' => null, 'lease_start_date' => '2026-05-01', 'lease_end_date' => '2027-04-30']);
        $byName  = $this->lease(['unit_id' => null, 'unit' => 'Flat 2']);
        $this->lease(['unit_id' => null, 'unit' => 'Flat 2', 'property_code' => null, 'lease_start_date' => '2026-05-01', 'lease_end_date' => '2027-04-30']);
        $other   = $this->lease(['unit_id' => null, 'unit' => 'Flat 3']);
        $this->lease(['unit_id' => null, 'unit' => 'Flat 3', 'property_code' => 'OTH', 'property_name' => 'Other', 'lease_start_date' => '2026-05-01', 'lease_end_date' => '2027-04-30']);
        $noUnit  = $this->lease(['unit_id' => null, 'unit' => null]);

        $this->assertTrue($byId->isReplaced());
        $this->assertTrue($byName->isReplaced());
        $this->assertFalse($other->isReplaced());
        $this->assertFalse($noUnit->isReplaced());

        $rolling = LeaseContract::rolling()->pluck('id');
        foreach (LeaseContract::withReplaced()->get() as $loaded) {
            $fresh = LeaseContract::find($loaded->id);
            $this->assertSame($fresh->isReplaced(), $loaded->isReplaced(), "lease {$loaded->id}");
            $this->assertSame($fresh->renews(), $rolling->contains($loaded->id), "lease {$loaded->id}");
        }
        $this->assertSame('Replaced', $byId->status_label);
    }

    public function test_index_filters_and_counts_follow_the_rule(): void
    {
        $this->lease(['lease_agreement_no' => 'LA-ROLLED']);
        // Rolls to 14 Jan 2027, so its current term ends within 30 days.
        $this->lease(['lease_agreement_no' => 'LA-SOON', 'unit_id' => null, 'unit' => 'Flat 2', 'lease_start_date' => '2025-01-15', 'lease_end_date' => '2026-01-14']);
        $this->lease(['lease_agreement_no' => 'LA-GONE', 'unit_id' => null, 'unit' => 'Flat 3'])->terminate(Carbon::parse('2026-03-31'));

        $this->get(route('lease-contracts.index', ['status' => 'active']))->assertSee('LA-ROLLED')->assertSee('LA-SOON')->assertDontSee('LA-GONE')
            ->assertViewHas('stats', fn ($s) => $s === ['total' => 3, 'active' => 2, 'expiring' => 1, 'expired' => 1]);
        $this->get(route('lease-contracts.index', ['status' => 'expiring']))->assertSee('LA-SOON')->assertSee('14 Jan 2027')->assertDontSee('LA-ROLLED');
        $this->get(route('lease-contracts.index', ['status' => 'expired']))->assertSee('LA-GONE')->assertDontSee('LA-ROLLED');
    }

    public function test_monthly_invoices_cover_ended_and_about_to_renew_leases(): void
    {
        $ended = $this->lease();
        $soon  = $this->lease(['unit_id' => null, 'unit' => 'Flat 2', 'lease_start_date' => '2026-01-01', 'lease_end_date' => '2026-12-31']);
        $gone  = $this->lease(['unit_id' => null, 'unit' => 'Flat 3']);
        $gone->terminate(Carbon::parse('2026-12-31'));

        $this->post(route('invoices.generate-monthly'), ['invoice_date' => '2027-01-01'])->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing([$ended->tenant_id, $soon->tenant_id], Invoice::pluck('tenant_id')->all());
    }

    public function test_the_rent_schedule_runs_to_this_month(): void
    {
        $rows = app(RentScheduleService::class)->build($this->lease()->tenant);

        $this->assertSame('2026-12', $rows->last()['month']->format('Y-m'));
    }

    public function test_importing_a_new_contract_ends_the_one_it_replaces(): void
    {
        $old = $this->lease(['lease_agreement_no' => 'LA-OLD', 'lease_end_date' => '2027-03-31', 'rent_end_date' => '2027-03-31']);
        Tenant::create(['name' => 'New Tenant', 'tenant_type' => 'individual']);
        $csv = "Date,Lease Agreement No,Tenant Name,Property Code,Unit,Lease Start Date,Lease End Date\n"
            ."2027-01-01,LA-NEW,New Tenant,MBT,Flat 1,2027-01-01,2027-12-31\n";

        $this->post(route('import.contracts'), ['file' => UploadedFile::fake()->createWithContent('c.csv', $csv)])->assertSessionHasNoErrors();

        $this->assertTrue(LeaseContract::where('lease_agreement_no', 'LA-NEW')->exists());
        $this->assertSame('2026-12-31', $old->fresh()->lease_end_date->toDateString());
        $this->assertSame('Replaced by LA-NEW', $old->fresh()->termination_reason);
    }

    public function test_a_terminated_contract_cannot_be_extended_by_editing(): void
    {
        $lease = $this->lease();
        $lease->terminate(Carbon::parse('2026-03-31'));
        $data = [
            'date' => '2025-04-01', 'lease_agreement_no' => $lease->lease_agreement_no, 'tenant_id' => $lease->tenant_id,
            'lease_start_date' => '2025-04-01', 'vat_enabled' => false,
        ];

        $this->put(route('lease-contracts.update', $lease), $data + ['lease_end_date' => '2027-03-31'])
            ->assertSessionHasErrors(['lease_end_date' => 'This contract was terminated on 31 Mar 2026. Cancel the termination before moving the end date later.']);
        $this->put(route('lease-contracts.update', $lease), $data + ['lease_end_date' => '2026-03-31'])->assertSessionHasNoErrors();
        $this->get(route('lease-contracts.edit', $lease))->assertSee('max="2026-03-31"', false);
    }

    public function test_pages_say_what_happens_next(): void
    {
        $lease = $this->lease(['lease_start_date' => '2026-01-16', 'lease_end_date' => '2027-01-15']);
        $this->assertSame('Renews soon', $lease->status_label);

        foreach ([route('lease-contracts.show', $lease), route('tenants.show', $lease->tenant_id), route('property-units.show', $this->unit), route('buildings.show', $this->building)] as $url) {
            $this->get($url)->assertOk()->assertSee('Renews soon')->assertDontSee('Expired');
        }

        $lease->terminate(Carbon::parse('2027-01-10'));
        $this->assertSame('Ending soon', $lease->fresh()->status_label);
    }
}
