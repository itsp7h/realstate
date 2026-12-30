<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Building;
use App\Models\LeaseContract;
use App\Models\PropertyUnit;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Leases renew by themselves until someone terminates them.
 */
class LeaseAutoRenewalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-29 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function unit(string $name = 'Flat 1'): PropertyUnit
    {
        $building = Building::firstOrCreate(['property_code' => 'MBT'], ['property_name' => 'Marina Bay Tower']);

        return PropertyUnit::create([
            'building_id'   => $building->id,
            'property_name' => 'Marina Bay Tower',
            'property_code' => 'MBT',
            'unit_name'     => $name,
        ]);
    }

    private function lease(array $overrides = []): LeaseContract
    {
        $tenant = Tenant::create(['name' => 'Yousif Kanoo', 'tenant_type' => 'individual']);

        return LeaseContract::create(array_merge([
            'date'               => '2025-04-01',
            'lease_agreement_no' => 'LA-'.uniqid(),
            'tenant_id'          => $tenant->id,
            'tenant_name'        => 'Yousif Kanoo',
            'property_name'      => 'Marina Bay Tower',
            'property_code'      => 'MBT',
            'unit'               => 'Flat 1',
            'lease_start_date'   => '2025-04-01',
            'lease_end_date'     => '2026-03-31',
            'rent_end_date'      => '2026-03-31',
            'rent_per_month'     => 300,
        ], $overrides));
    }

    // ── Model ────────────────────────────────────────────────────

    public function test_term_length_is_the_signed_length_in_months(): void
    {
        $this->assertSame(12, $this->lease()->termMonths());
        $this->assertSame(24, $this->lease(['lease_end_date' => '2027-03-31'])->termMonths());
        $this->assertSame(1, $this->lease(['lease_end_date' => '2025-04-10'])->termMonths());
    }

    public function test_an_ended_lease_rolls_over_until_it_covers_today(): void
    {
        $lease = $this->lease(['lease_start_date' => '2024-04-01', 'lease_end_date' => '2025-03-31', 'rent_end_date' => '2025-03-31']);

        $this->assertSame(2, $lease->renewIfDue());

        $lease->refresh();
        $this->assertSame('2027-03-31', $lease->lease_end_date->toDateString());
        $this->assertSame('2025-03-31', $lease->original_lease_end_date->toDateString());
        $this->assertSame(2, $lease->renewal_count);
        $this->assertSame('2027-03-31', $lease->rent_end_date->toDateString(), 'rent runs with the lease');
        $this->assertSame('active', $lease->status);
    }

    public function test_a_later_renewal_keeps_the_original_term_length(): void
    {
        $lease = $this->lease(['lease_start_date' => '2024-04-01', 'lease_end_date' => '2025-03-31']);
        $lease->renewIfDue();

        // The stretched end date must not double the next term.
        $this->assertSame(12, $lease->fresh()->termMonths());
    }

    public function test_a_rent_end_date_that_differs_from_the_lease_is_left_alone(): void
    {
        $lease = $this->lease(['rent_end_date' => '2026-01-31', 'service_end_date' => '2026-03-31']);
        $lease->renewIfDue();

        $lease->refresh();
        $this->assertSame('2026-01-31', $lease->rent_end_date->toDateString());
        $this->assertSame('2027-03-31', $lease->service_end_date->toDateString());
    }

    public function test_a_running_lease_is_not_touched(): void
    {
        $lease = $this->lease(['lease_end_date' => '2027-03-31']);

        $this->assertSame(0, $lease->renewIfDue());
        $this->assertSame(0, $lease->fresh()->renewal_count);
    }

    public function test_a_terminated_lease_does_not_renew(): void
    {
        $lease = $this->lease();
        $lease->terminate(Carbon::parse('2026-03-31'), 'Moved out');

        $this->assertSame(0, $lease->renewIfDue());
        $this->assertSame('2026-03-31', $lease->fresh()->lease_end_date->toDateString());
        $this->assertSame('expired', $lease->fresh()->status);
    }

    public function test_a_lease_replaced_on_the_same_unit_does_not_renew(): void
    {
        $unit = $this->unit();
        $old  = $this->lease(['unit_id' => $unit->id]);
        $new  = $this->lease(['unit_id' => $unit->id, 'lease_start_date' => '2026-05-01', 'lease_end_date' => '2027-04-30']);

        $this->assertTrue($old->successor()->is($new));
        $this->assertSame(0, $old->renewIfDue());
    }

    public function test_replacement_is_found_by_unit_name_when_unit_id_is_blank(): void
    {
        $old = $this->lease();
        $this->lease(['lease_start_date' => '2026-05-01', 'lease_end_date' => '2027-04-30']);

        $this->assertSame(0, $old->renewIfDue());
    }

    public function test_a_lease_on_a_same_named_flat_in_another_building_is_not_a_replacement(): void
    {
        $old = $this->lease();
        $this->lease(['property_code' => 'OTH', 'property_name' => 'Other Tower', 'lease_start_date' => '2026-05-01', 'lease_end_date' => '2027-04-30']);

        $this->assertSame(1, $old->renewIfDue());
    }

    public function test_a_renewed_lease_keeps_the_unit_occupied_and_the_tenant_current(): void
    {
        $unit  = $this->unit();
        $lease = $this->lease(['unit_id' => $unit->id]);

        // In force before the nightly run has saved anything, and after it.
        $this->assertTrue($unit->activeContract()->first()->is($lease));

        $lease->renewIfDue();

        $this->assertTrue($unit->activeContract()->first()->is($lease));
        $this->assertTrue($lease->tenant->activeLease()->first()->is($lease));
    }

    // ── Command ──────────────────────────────────────────────────

    public function test_the_command_renews_due_leases_and_logs_it(): void
    {
        $due     = $this->lease(['lease_agreement_no' => 'LA-DUE']);
        $running = $this->lease(['lease_agreement_no' => 'LA-RUNNING', 'unit' => 'Flat 2', 'lease_end_date' => '2027-06-30']);

        $this->artisan('leases:auto-renew')
            ->expectsOutputToContain('LA-DUE')
            ->doesntExpectOutputToContain('LA-RUNNING')
            ->expectsOutputToContain('1 lease(s) renewed.')
            ->assertExitCode(0);

        $this->assertSame('2027-03-31', $due->fresh()->lease_end_date->toDateString());
        $this->assertSame('2027-06-30', $running->fresh()->lease_end_date->toDateString());
        $this->assertTrue(AuditLog::where('action', 'auto-renewed')->exists());
    }

    public function test_the_command_dry_run_saves_nothing(): void
    {
        $lease = $this->lease(['lease_agreement_no' => 'LA-DRY']);

        $this->artisan('leases:auto-renew', ['--dry-run' => true])
            ->expectsOutputToContain('LA-DRY')
            ->expectsOutputToContain('1 lease(s) would be renewed.')
            ->assertExitCode(0);

        $this->assertSame('2026-03-31', $lease->fresh()->lease_end_date->toDateString());
    }

    public function test_the_command_reports_replaced_leases_as_skipped(): void
    {
        $this->lease(['lease_agreement_no' => 'LA-OLD']);
        $this->lease(['lease_agreement_no' => 'LA-NEW', 'lease_start_date' => '2026-05-01', 'lease_end_date' => '2027-04-30']);

        $this->artisan('leases:auto-renew')
            ->expectsOutputToContain('skip  LA-OLD — replaced by LA-NEW')
            ->expectsOutputToContain('0 lease(s) renewed.')
            ->assertExitCode(0);
    }

    public function test_the_command_is_scheduled_daily(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('leases:auto-renew')->assertExitCode(0);
    }

    // ── Terminate / reinstate ────────────────────────────────────

    public function test_terminating_ends_the_contract_and_its_rent_on_that_date(): void
    {
        $lease = $this->lease(['lease_end_date' => '2027-03-31', 'rent_end_date' => '2027-03-31']);

        $this->post(route('lease-contracts.terminate', $lease), [
            'terminated_on'      => '2027-01-15',
            'termination_reason' => 'Tenant gave notice',
        ])->assertRedirect(route('lease-contracts.show', $lease))->assertSessionHas('success');

        $lease->refresh();
        $this->assertSame('2027-01-15', $lease->terminated_on->toDateString());
        $this->assertSame('2027-01-15', $lease->lease_end_date->toDateString());
        $this->assertSame('2027-01-15', $lease->rent_end_date->toDateString());
        $this->assertSame('Tenant gave notice', $lease->termination_reason);
    }

    public function test_terminating_requires_a_date(): void
    {
        $lease = $this->lease();

        $this->post(route('lease-contracts.terminate', $lease), [])
            ->assertSessionHasErrors(['terminated_on' => 'Enter the date the contract ends.']);

        $this->assertNull($lease->fresh()->terminated_on);
    }

    public function test_terminating_before_the_start_is_rejected(): void
    {
        $lease = $this->lease();

        $this->post(route('lease-contracts.terminate', $lease), ['terminated_on' => '2025-03-01'])
            ->assertSessionHasErrors('terminated_on');
    }

    public function test_termination_reason_is_capped_and_json_gets_422(): void
    {
        $lease = $this->lease();

        $this->postJson(route('lease-contracts.terminate', $lease), [
            'terminated_on'      => '2026-12-31',
            'termination_reason' => str_repeat('x', 501),
        ])->assertStatus(422)->assertJsonValidationErrors('termination_reason');
    }

    public function test_cancelling_a_termination_lets_the_lease_renew_again(): void
    {
        $lease = $this->lease();
        $lease->terminate(Carbon::parse('2026-03-31'));

        $this->delete(route('lease-contracts.reinstate', $lease))
            ->assertRedirect(route('lease-contracts.show', $lease));

        $lease->refresh();
        $this->assertNull($lease->terminated_on);
        $this->assertSame(1, $lease->renewIfDue());
    }

    public function test_a_new_contract_on_the_unit_ends_the_one_rolling_over_there(): void
    {
        $unit = $this->unit();
        $old  = $this->lease(['unit_id' => $unit->id, 'lease_agreement_no' => 'LA-OLD', 'lease_end_date' => '2027-03-31', 'rent_end_date' => '2027-03-31']);
        $tenant = Tenant::create(['name' => 'New Tenant', 'tenant_type' => 'individual']);

        $this->post(route('lease-contracts.store'), [
            'date'               => '2027-01-01',
            'lease_agreement_no' => 'LA-NEW',
            'tenant_id'          => $tenant->id,
            'unit_id'            => $unit->id,
            'unit'               => 'Flat 1',
            'property_name'      => 'Marina Bay Tower',
            'property_code'      => 'MBT',
            'lease_start_date'   => '2027-01-01',
            'lease_end_date'     => '2027-12-31',
            'vat_enabled'        => false,
        ])->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, 'LA-OLD'));

        $old->refresh();
        $this->assertSame('2026-12-31', $old->terminated_on->toDateString());
        $this->assertSame('2026-12-31', $old->lease_end_date->toDateString());
        $this->assertSame('Replaced by LA-NEW', $old->termination_reason);
    }

    public function test_a_new_contract_elsewhere_leaves_other_leases_alone(): void
    {
        $old    = $this->lease(['lease_end_date' => '2027-03-31']);
        $tenant = Tenant::create(['name' => 'New Tenant', 'tenant_type' => 'individual']);

        $this->post(route('lease-contracts.store'), [
            'date'               => '2027-01-01',
            'lease_agreement_no' => 'LA-ELSEWHERE',
            'tenant_id'          => $tenant->id,
            'unit'               => 'Flat 9',
            'property_code'      => 'MBT',
            'lease_start_date'   => '2027-01-01',
            'lease_end_date'     => '2027-12-31',
            'vat_enabled'        => false,
        ])->assertSessionHasNoErrors();

        $this->assertNull($old->fresh()->terminated_on);
    }

    // ── Pages ────────────────────────────────────────────────────

    public function test_show_page_says_when_the_contract_renews(): void
    {
        $lease = $this->lease(['lease_end_date' => '2027-03-31']);

        $this->get(route('lease-contracts.show', $lease))
            ->assertOk()
            ->assertSee('Renews automatically on')
            ->assertSee('01 Apr 2027')
            ->assertSee('Terminate contract');
    }

    public function test_show_page_says_when_a_terminated_contract_ends(): void
    {
        $lease = $this->lease(['lease_end_date' => '2027-03-31']);
        $lease->terminate(Carbon::parse('2027-02-28'), 'Moving abroad');

        $this->get(route('lease-contracts.show', $lease))
            ->assertOk()
            ->assertSee('ends on')
            ->assertSee('28 Feb 2027')
            ->assertSee('Moving abroad')
            ->assertSee('Cancel termination')
            ->assertDontSee('Renews automatically on');
    }

    public function test_index_can_filter_to_terminated_contracts(): void
    {
        $this->lease(['lease_agreement_no' => 'LA-KEEP', 'lease_end_date' => '2027-03-31']);
        $gone = $this->lease(['lease_agreement_no' => 'LA-GONE', 'unit' => 'Flat 2']);
        $gone->terminate(Carbon::parse('2026-03-31'));

        $this->get(route('lease-contracts.index', ['status' => 'terminated']))
            ->assertOk()
            ->assertSee('LA-GONE')
            ->assertDontSee('LA-KEEP');
    }
}
