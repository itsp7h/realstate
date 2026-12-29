<?php

namespace Tests\Feature\GenUI\Datasets;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Leases renew until terminated: the AI datasets must say which ones are actually ending. */
class LeasingRenewalFlagTest extends TestCase
{
    use BuildsRealEstateData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-15 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_lease_rows_flag_auto_renewal_and_termination(): void
    {
        $b = $this->makeBuilding();
        $rolls = $this->makeLease($this->makeTenant('Rolls'), $this->makeUnit($b, null, 'U1'), '2025-07-01', '2026-06-30');
        $ends  = $this->makeLease($this->makeTenant('Ends'), $this->makeUnit($b, null, 'U2'), '2025-07-01', '2026-06-30');
        $ends->terminate(Carbon::parse('2026-06-30'), 'Notice given');

        foreach (['leasing.leases', 'leasing.expiries'] as $key) {
            $rows = collect($this->fetchDataset($key)->rows)->keyBy('lease_id');

            $this->assertTrue($rows[$rolls->id]['renews_automatically'], $key);
            $this->assertNull($rows[$rolls->id]['terminated_on'], $key);
            $this->assertFalse($rows[$ends->id]['renews_automatically'], $key);
            $this->assertSame('2026-06-30', Carbon::parse($rows[$ends->id]['terminated_on'])->toDateString(), $key);
        }

        $this->assertStringContainsString('renew automatically', $this->dataset('leasing.leases')->calculation());
    }
}
