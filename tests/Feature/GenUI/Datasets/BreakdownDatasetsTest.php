<?php

namespace Tests\Feature\GenUI\Datasets;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class BreakdownDatasetsTest extends TestCase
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

    public function test_pnl_by_building_and_by_tenant(): void
    {
        $a = $this->makeBuilding('Tower A', 'TA1');
        $this->makeBuilding('Tower B', 'TB1');
        $t1 = $this->makeTenant('One');
        $t2 = $this->makeTenant('Two');
        $this->makeTenant('Idle');
        $this->pay($this->makeInvoice($t1, '2026-02-01', 400), 400, '2026-02-02');
        $this->pay($this->makeInvoice($t2, '2026-02-01', 100.5, 0, ['property_name' => 'Tower B', 'type' => 'utilities']), 100.5, '2026-02-03');
        $lease = $this->makeLease($t1, null, '2026-01-01', '2026-12-31');
        $this->makeEwaBill($lease, '2026-03-01', '2026-03-20', 80, 30); // landlord 50
        // Approved maintenance in Tower A: portfolio cost, not a tenant's.
        $this->makeRequest('completed', '2026-03-05', ['building_id' => $a->id, 'approved_dept_head' => 'Boss', 'selected_quotation' => 1, 'quotation_1' => 75.25]);

        $byB = array_column($this->fetchDataset('finance.pnl_by_building')->rows, null, 'building');
        $this->assertSame('400.000', $byB['Tower A']['total_revenue']);
        $this->assertSame('125.250', $byB['Tower A']['total_expense']);
        $this->assertSame('274.750', $byB['Tower A']['net_profit']);
        $this->assertSame('100.500', $byB['Tower B']['utilities_collected']);

        $byT = array_column($this->fetchDataset('finance.pnl_by_tenant')->rows, null, 'tenant');
        $this->assertSame(['One', 'Two'], array_keys($byT)); // Idle omitted
        $this->assertSame('350.000', $byT['One']['net_contribution']);
        $this->assertSame('100.500', $byT['Two']['net_contribution']);
        $this->assertCount(3, $this->fetchDataset('finance.pnl_by_tenant', ['include_zero' => true])->rows);
    }

    public function test_tenant_balances_and_rent_schedule(): void
    {
        $t = $this->makeTenant();
        $this->makeLease($t, null, '2026-04-01', '2027-03-31', 250.5);
        $this->pay($this->makeInvoice($t, '2025-12-01', 100), 40, '2025-12-15');   // opening 60
        $apr = $this->makeInvoice($t, '2026-04-01', 250.5);
        $this->pay($apr, 250.5, '2026-04-03');
        $this->makeInvoice($t, '2026-05-01', 250.5);

        $row = $this->fetchDataset('finance.tenant_balances')->rows[0];
        $this->assertSame(['60.000', '501.000', '250.500', '310.500'], [$row['opening_balance'], $row['billed'], $row['received'], $row['closing_balance']]);

        $sched = $this->fetchDataset('finance.rent_schedule', ['tenant_id' => $t->id])->rows;
        $this->assertSame(['2026-04', '2026-05', '2026-06'], array_column($sched, 'month'));
        $this->assertSame(['paid', 'unpaid', 'not_invoiced'], array_column($sched, 'status'));
        $this->assertSame(['0.000', '250.500', '250.500'], array_column($sched, 'remaining'));
    }

    public function test_maintenance_age_and_summary(): void
    {
        $this->makeRequest('open', '2026-05-01');                                 // 45 days, stale
        $this->makeRequest('waiting_approval', '2026-06-10', ['selected_quotation' => 2, 'quotation_2' => 30.5]); // 5 days
        $this->makeRequest('completed', '2026-01-01');

        $rows = $this->fetchDataset('maintenance.requests')->rows;
        $this->assertSame([5, 45, null], array_column($rows, 'age_days'));
        $this->assertSame([false, true, false], array_column($rows, 'is_stale'));
        $this->assertCount(2, $this->fetchDataset('maintenance.requests', ['open_only' => true])->rows);
        $this->assertCount(1, $this->fetchDataset('maintenance.requests', ['stage' => 'closed'])->rows);

        $sum = array_column($this->fetchDataset('maintenance.summary')->rows, null, 'status');
        $this->assertCount(7, $sum);
        $this->assertSame(1, $sum['open']['stale']);
        $this->assertSame('45.0', $sum['open']['avg_age_days']);
        $this->assertSame('30.500', $sum['waiting_approval']['approved_cost']);
        $this->assertNull($sum['completed']['avg_age_days']);
        $this->assertSame('Needs attention', $sum['open']['stage']);
    }
}
