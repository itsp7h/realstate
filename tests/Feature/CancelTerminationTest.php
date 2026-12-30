<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\LeaseContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CancelTerminationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-30 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function lease(array $overrides = []): LeaseContract
    {
        return LeaseContract::create(array_merge([
            'date' => '2026-04-01', 'lease_agreement_no' => 'LA-1', 'tenant_name' => 'Yousif Kanoo',
            'property_code' => 'MBT', 'unit' => 'Flat 1',
            'lease_start_date' => '2026-04-01', 'lease_end_date' => '2027-03-31',
            'rent_end_date' => '2027-03-31', 'service_end_date' => '2026-08-31', 'rent_per_month' => 300,
        ], $overrides));
    }

    private function terminate(LeaseContract $lease, string $date): void
    {
        $this->post(route('lease-contracts.terminate', $lease), ['terminated_on' => $date, 'termination_reason' => 'Mistake'])->assertSessionHasNoErrors();
    }

    private function dates(LeaseContract $lease): array
    {
        $lease = $lease->fresh();

        return [$lease->lease_end_date->toDateString(), $lease->rent_end_date?->toDateString(), $lease->service_end_date?->toDateString()];
    }

    public function test_the_original_dates_come_back(): void
    {
        $lease = $this->lease();
        $this->terminate($lease, '2026-12-31');
        $this->assertSame(['2026-12-31', '2026-12-31', '2026-08-31'], $this->dates($lease));

        $this->delete(route('lease-contracts.reinstate', $lease))
            ->assertRedirect(route('lease-contracts.show', $lease))
            ->assertSessionHas('success', 'Termination cancelled. The current term ends on 31 Mar 2027, then the contract renews automatically.');

        $this->assertSame(['2027-03-31', '2027-03-31', '2026-08-31'], $this->dates($lease));
        $this->assertNull($lease->fresh()->terminated_on);
        $this->assertNull($lease->fresh()->termination_reason);
        $this->assertSame(12, $lease->fresh()->termMonths());
    }

    public function test_an_ended_lease_goes_back_to_renewing_on_its_own_cycle(): void
    {
        $lease = $this->lease(['lease_start_date' => '2025-04-01', 'lease_end_date' => '2026-03-31', 'rent_end_date' => '2026-03-31']);
        $this->terminate($lease, '2026-11-15');
        $this->delete(route('lease-contracts.reinstate', $lease));

        $this->assertSame('2026-03-31', $this->dates($lease)[0]);
        $this->assertSame('2027-03-31', $lease->fresh()->current_end_date->toDateString());
    }

    public function test_changing_the_termination_date_still_leads_back_to_the_real_dates(): void
    {
        $lease = $this->lease();
        $this->terminate($lease, '2026-12-31');
        $this->terminate($lease, '2027-01-31');
        $this->delete(route('lease-contracts.reinstate', $lease));

        $this->assertSame(['2027-03-31', '2027-03-31', '2026-08-31'], $this->dates($lease));
    }

    public function test_the_latest_termination_is_the_one_undone(): void
    {
        $lease = $this->lease();
        $this->terminate($lease, '2026-12-31');
        $this->delete(route('lease-contracts.reinstate', $lease));
        $lease->refresh()->update(['lease_end_date' => '2027-06-30', 'rent_end_date' => '2027-06-30']);
        $this->terminate($lease, '2027-01-31');
        $this->delete(route('lease-contracts.reinstate', $lease));

        $this->assertSame('2027-06-30', $this->dates($lease)[0]);
    }

    public function test_a_date_corrected_after_the_termination_is_kept(): void
    {
        $lease = $this->lease();
        $this->terminate($lease, '2026-12-31');
        $lease->refresh()->update(['rent_end_date' => '2026-10-31']);
        $this->delete(route('lease-contracts.reinstate', $lease));

        $this->assertSame(['2027-03-31', '2026-10-31', '2026-08-31'], $this->dates($lease));
    }

    public function test_it_asks_for_a_check_when_the_history_was_cleared(): void
    {
        $lease = $this->lease();
        $this->terminate($lease, '2026-12-31');
        AuditLog::truncate();

        $this->delete(route('lease-contracts.reinstate', $lease))
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Check the lease, rent and service end dates'));
        $this->assertSame('2026-12-31', $this->dates($lease)[0]);
        $this->assertNull($lease->fresh()->terminated_on);
    }

    public function test_it_is_refused_once_another_contract_has_the_unit(): void
    {
        $lease = $this->lease();
        $this->terminate($lease, '2026-12-31');
        $this->lease(['lease_agreement_no' => 'LA-2', 'tenant_name' => 'New Tenant', 'lease_start_date' => '2027-01-01', 'lease_end_date' => '2027-12-31']);

        $this->delete(route('lease-contracts.reinstate', $lease))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'LA-2 (New Tenant) has taken over this unit'));
        $this->assertSame('2026-12-31', $lease->fresh()->terminated_on->toDateString());
    }

    public function test_a_running_contract_has_nothing_to_cancel(): void
    {
        $lease = $this->lease();

        $this->delete(route('lease-contracts.reinstate', $lease))->assertSessionHas('error', 'This contract is not terminated.');
        $this->assertSame('2027-03-31', $this->dates($lease)[0]);
    }
}
