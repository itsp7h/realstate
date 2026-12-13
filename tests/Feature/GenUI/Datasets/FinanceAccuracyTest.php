<?php

namespace Tests\Feature\GenUI\Datasets;

use App\GenUI\Adapters\RealEstate\Support;
use App\GenUI\Data\Decimal;
use App\Models\EwaBill;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Revenue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Hand-computed figures, to the fils, against the datasets that wrap the report services. */
class FinanceAccuracyTest extends TestCase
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

    public function test_pnl_monthly_matches_hand_computed_months(): void
    {
        $b = $this->makeBuilding();
        $t = $this->makeTenant();
        $l = $this->makeLease($t, null, '2026-01-01', '2026-12-31');

        // March: two rent receipts = 1250.500
        $inv = $this->makeInvoice($t, '2026-03-01', 1500);
        $this->pay($inv, 1000.25, '2026-03-10');
        $this->pay($inv, 250.25, '2026-03-20');

        // April: EWA receipt 100.125 + logged revenue 10.000 = 110.125 income;
        // landlord EWA share (150 − 100) 50.000 + logged expense 20.005 = 70.005 expense
        $bill = $this->makeEwaBill($l, '2026-04-05', '2026-04-20', 150, 100);
        $this->payEwa($bill, 100.125, '2026-04-18');
        Revenue::create(['building_id' => $b->id, 'category' => 'parking_fee', 'amount' => 10, 'revenue_date' => '2026-04-02']);
        Expense::create(['building_id' => $b->id, 'category' => 'cleaning', 'amount' => 20.005, 'expense_date' => '2026-04-03']);

        // A July payment is in the future: July must not appear at all.
        $frame = $this->fetchDataset('finance.pnl_monthly', ['year' => 2026]);

        $this->assertSame(['2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06'], array_column($frame->rows, 'month'));
        $byMonth = array_column($frame->rows, null, 'month');
        $this->assertSame('1250.500', $byMonth['2026-03']['income']);
        $this->assertSame('0.000', $byMonth['2026-03']['expenses']);
        $this->assertSame('1250.500', $byMonth['2026-03']['profit']);
        $this->assertSame('110.125', $byMonth['2026-04']['income']);
        $this->assertSame('70.005', $byMonth['2026-04']['expenses']);
        $this->assertSame('40.120', $byMonth['2026-04']['profit']);
        $this->assertSame('0.000', $byMonth['2026-01']['income']);
        $this->assertSame(['from' => '2026-01-01', 'to' => '2026-06-15'], $frame->meta['period']);

        // The building filter matches by property name, so the April EWA and March rent stay in.
        $scoped = array_column($this->fetchDataset('finance.pnl_monthly', ['year' => 2026, 'building_id' => $b->id])->rows, null, 'month');
        $this->assertSame('1250.500', $scoped['2026-03']['income']);

        // A past year has all twelve months.
        $this->assertCount(12, $this->fetchDataset('finance.pnl_monthly', ['year' => 2025])->rows);

        // The statement over the same span agrees with the monthly sum.
        $st = array_column($this->fetchDataset('finance.pnl_statement', ['date_from' => '2026-03-01', 'date_to' => '2026-04-30'])->rows, 'amount', 'line_key');
        $this->assertSame('1250.500', $st['rent_collected']);
        $this->assertSame('100.125', $st['ewa_collected']);
        $this->assertSame('1360.625', $st['total_revenue']);
        $this->assertSame('70.005', $st['total_expense']);
        $this->assertSame('1290.620', $st['net_profit']);

        // Signed amounts (for waterfalls) sum to net profit across the line items.
        $lines = array_filter($this->fetchDataset('finance.pnl_statement', ['date_from' => '2026-03-01', 'date_to' => '2026-04-30'])->rows, fn ($r) => $r['row_type'] === 'line');
        $this->assertSame('1290.620', \App\GenUI\Data\Decimal::round(\App\GenUI\Data\Decimal::sum(array_column($lines, 'signed_amount')), 3));
    }

    /** Scenario shared by the ageing tests; today is 2026-06-15. */
    private function ageingScenario(): array
    {
        $a = $this->makeTenant('Alpha');
        $b = $this->makeTenant('Bravo');

        // Alpha: 500 + 10 % VAT = 550, paid 100 → 450.000, 14 days → under 60
        $i1 = $this->makeInvoice($a, '2026-06-01', 500, 10);
        $this->pay($i1, 100, '2026-06-05');
        // Alpha: 300.500, 106 days → 60–120
        $this->makeInvoice($a, '2026-03-01', 300.5);
        // Alpha: general credit note −25.000 (own line, under 60)
        $this->note($a, null, 'credit', 25, '2026-06-10');

        // Bravo: 200 − 50 credit note on the invoice = 150.000, 156 days → over 120
        $i3 = $this->makeInvoice($b, '2026-01-10', 200);
        $this->note($b, $i3, 'credit', 50, '2026-02-01');
        // Bravo: EWA tenant share 80.250 due 2026-05-20 → 26 days → under 60
        $lease = $this->makeLease($b, null, '2026-01-01', '2026-12-31');
        $this->makeEwaBill($lease, '2026-05-01', '2026-05-20', 120.25, 80.25);

        // A fully settled invoice never appears.
        $paid = $this->makeInvoice($b, '2026-04-01', 75);
        $this->pay($paid, 75, '2026-04-02');

        return [$a, $b];
    }

    public function test_receivables_aging_buckets(): void
    {
        $this->ageingScenario();

        $frame = $this->fetchDataset('finance.receivables_aging');
        $rows = array_column($frame->rows, null, 'bucket');

        $this->assertSame(['lt60', 'b60_120', 'gt120'], array_column($frame->rows, 'bucket'));
        $this->assertSame('505.250', $rows['lt60']['amount']);       // 450 + 80.25 − 25
        $this->assertSame(2, $rows['lt60']['tenant_count']);
        $this->assertSame('300.500', $rows['b60_120']['amount']);
        $this->assertSame(1, $rows['b60_120']['tenant_count']);
        $this->assertSame('150.000', $rows['gt120']['amount']);
        $this->assertSame(1, $rows['gt120']['tenant_count']);
        $this->assertSame('955.750', $frame->meta['total_outstanding']);
        $this->assertSame('52.9', $rows['lt60']['share_pct']);       // 505.25 / 955.75
        $this->assertSame([1, 2, 3], array_column($frame->rows, 'sort_order'));
        $this->assertSame('2026-06-15', $frame->meta['as_of_date']);
    }

    public function test_outstanding_by_tenant(): void
    {
        [$a, $b] = $this->ageingScenario();

        $rows = $this->fetchDataset('finance.outstanding_by_tenant')->rows;

        $this->assertSame([$a->id, $b->id], array_column($rows, 'tenant_id'));
        $this->assertSame(['725.500', '425.000', '300.500', '0.000'], [$rows[0]['pending'], $rows[0]['lt60'], $rows[0]['b60_120'], $rows[0]['gt120']]);
        $this->assertSame(['230.250', '80.250', '0.000', '150.000'], [$rows[1]['pending'], $rows[1]['lt60'], $rows[1]['b60_120'], $rows[1]['gt120']]);

        // A date window drops bills outside it.
        $window = $this->fetchDataset('finance.outstanding_by_tenant', ['date_from' => '2026-05-01'])->rows;
        $this->assertSame(['425.000', '80.250'], array_column($window, 'pending'));
    }

    public function test_tenant_ledger_running_balance(): void
    {
        $t = $this->makeTenant('Ledger Co');
        $lease = $this->makeLease($t, null, '2026-01-01', '2026-12-31');

        $i1 = $this->makeInvoice($t, '2026-01-01', 1000.5);          // +1000.500
        $this->pay($i1, 750.25, '2026-01-15');                          // −750.250 → 250.250
        $this->makeEwaBill($lease, '2026-02-01', '2026-02-20', 90.125); // +90.125  → 340.375
        $this->note($t, $i1, 'debit', 9.625, '2026-02-10');             // +9.625   → 350.000
        $this->note($t, null, 'credit', 100, '2026-03-01');             // −100.000 → 250.000
        $this->makeInvoice($this->makeTenant('Someone else'), '2026-01-02', 999);

        $frame = $this->fetchDataset('finance.tenant_ledger', ['tenant_id' => $t->id]);

        $this->assertSame(['2026-01-01', '2026-01-15', '2026-02-01', '2026-02-10', '2026-03-01'], array_column($frame->rows, 'date'));
        $this->assertSame(['1000.500', '0.000', '90.125', '9.625', '0.000'], array_column($frame->rows, 'debit'));
        $this->assertSame(['0.000', '750.250', '0.000', '0.000', '100.000'], array_column($frame->rows, 'credit'));
        $this->assertSame(['1000.500', '250.250', '340.375', '350.000', '250.000'], array_column($frame->rows, 'balance'));
        $this->assertSame('250.000', $frame->meta['closing_balance']);
        $this->assertSame($i1->invoice_number, $frame->rows[0]['reference']);

        // Narrower range: running balance restarts at the window.
        $feb = $this->fetchDataset('finance.tenant_ledger', ['tenant_id' => $t->id, 'date_from' => '2026-02-01', 'date_to' => '2026-02-28']);
        $this->assertSame(['90.125', '99.750'], array_column($feb->rows, 'balance'));
        $this->assertSame(['from' => '2026-02-01', 'to' => '2026-02-28'], $feb->meta['period']);

        // The profile carries the same all-history ledger balance.
        $profile = $this->fetchDataset('leasing.tenant_profile', ['tenant_id' => $t->id])->rows[0];
        $this->assertSame('250.000', $profile['ledger_balance']);
        $this->assertSame('259.875', $profile['invoice_outstanding']); // 1000.5 − 750.25 + 9.625
        $this->assertSame('90.125', $profile['ewa_outstanding']);
    }

    public function test_batched_balances_match_the_model_accessors(): void
    {
        $t = $this->makeTenant();
        $lease = $this->makeLease($t, null, '2026-01-01', '2026-12-31');
        $i = $this->makeInvoice($t, '2026-02-01', 333.333, 10);
        $this->pay($i, 100.111, '2026-02-02');
        $this->note($t, $i, 'credit', 3.3, '2026-02-03');
        $this->note($t, $i, 'debit', 1.234, '2026-02-04');
        $bill = $this->makeEwaBill($lease, '2026-02-01', '2026-02-20', 70.5, 45.25);
        $this->payEwa($bill, 50, '2026-02-21'); // overpaid → balance floors at 0
        $bill2 = $this->makeEwaBill($lease, '2026-03-01', '2026-03-20', 33.333);

        $batched = Support::invoicesWithTotals()->find($i->id);
        $this->assertSame(round(Invoice::find($i->id)->balance_due, 3), (float) Decimal::of(Support::invoiceBalance($batched)));

        foreach ([$bill, $bill2] as $b) {
            $model = EwaBill::find($b->id);
            $row = Support::ewaBillsWithTotals()->find($b->id);
            $this->assertSame(round($model->balance_due, 3), (float) Support::ewaBalance($row));
            $this->assertSame(round($model->landlord_portion, 3), (float) Support::ewaLandlordPortion($row));
            $this->assertSame(round($model->effective_tenant_portion, 3), (float) Support::ewaTenantPortion($row));
        }

        $inv = $this->fetchDataset('finance.invoices', ['tenant_id' => $t->id])->rows[0];
        $this->assertSame('366.666', $inv['total']);
        $this->assertSame('264.489', $inv['balance_due']); // 366.666 − 100.111 − 3.3 + 1.234
        $this->assertSame('264.489', $this->fetchDataset('leasing.tenants')->rows[0]['outstanding']);
    }

    public function test_collections_vat_and_expenses(): void
    {
        $b = $this->makeBuilding();
        $t = $this->makeTenant();
        $lease = $this->makeLease($t, null, '2026-01-01', '2026-12-31');
        $i = $this->makeInvoice($t, '2026-04-01', 1000, 10);
        $this->pay($i, 600.4, '2026-04-02');
        $bill = $this->makeEwaBill($lease, '2026-04-03', '2026-04-20', 55.5);
        $this->payEwa($bill, 55.5, '2026-04-21');

        $col = $this->fetchDataset('finance.collections', ['date_from' => '2026-04-01', 'date_to' => '2026-04-30']);
        $this->assertSame(['invoice', 'ewa'], array_column($col->rows, 'source'));
        $this->assertSame(['600.400', '55.500'], array_column($col->rows, 'amount'));

        $vat = $this->fetchDataset('finance.vat_return', ['date_from' => '2026-04-01', 'date_to' => '2026-06-30']);
        $this->assertSame(['S', 'EXM-S'], array_column($vat->rows, 'tax_code'));
        $this->assertSame(['invoice', 'ewa_bill'], array_column($vat->rows, 'document_type'));
        $this->assertSame(['taxable_amount' => '1055.500', 'vat_amount' => '100.000', 'total_incl_vat' => '1155.500'], $vat->meta['totals']);
        // Default VAT period is the current quarter (Apr–Jun).
        $this->assertSame(['from' => '2026-04-01', 'to' => '2026-06-15'], $this->fetchDataset('finance.vat_return')->meta['period']);

        Expense::create(['building_id' => $b->id, 'category' => 'cleaning', 'amount' => 0.1, 'expense_date' => '2026-05-01']);
        Expense::create(['building_id' => $b->id, 'category' => 'cleaning', 'amount' => 0.2, 'expense_date' => '2026-05-02']);
        Expense::create(['building_id' => $b->id, 'category' => 'security', 'amount' => 0.7, 'expense_date' => '2026-05-03']);
        $exp = array_column($this->fetchDataset('finance.expenses_by_category')->rows, null, 'category');
        $this->assertSame('0.300', $exp['cleaning']['amount']);
        $this->assertSame(2, $exp['cleaning']['entries']);
        $this->assertSame('30.0', $exp['cleaning']['share_pct']);
        $this->assertSame('0.000', $exp['insurance']['amount']);
    }

    public function test_portfolio_overview_and_leases(): void
    {
        $b = $this->makeBuilding();
        $f = $this->makeFloor($b);
        $u1 = $this->makeUnit($b, $f, '101');
        $u2 = $this->makeUnit($b, $f, '102');
        $u3 = $this->makeUnit($b, $f, '103');
        $t = $this->makeTenant();
        $this->makeLease($t, $u1, '2026-01-01', '2026-12-31', 450.125);   // active
        $this->makeLease($t, $u2, '2026-01-01', '2026-07-01', 300.000);   // expiring (16 days)
        $this->makeLease($t, $u3, '2025-01-01', '2025-12-31', 999);       // expired
        $this->makeLease($t, $u3, '2026-07-01', '2027-06-30', 320);       // upcoming
        // Imported lease without unit link but with the building's code.
        $this->makeLease($t, null, '2026-01-01', '2026-12-31', 100, ['property_code' => 'TA1', 'property_name' => 'Tower A']);

        $o = $this->fetchDataset('portfolio.overview')->rows[0];
        $this->assertSame(3, $o['units']);
        $this->assertSame(2, $o['occupied_units']);
        $this->assertSame('66.7', $o['occupancy_pct']);
        $this->assertSame(3, $o['active_leases']);
        $this->assertSame(1, $o['leases_expiring_30d']);
        $this->assertSame('850.125', $o['contracted_monthly_rent']);
        $this->assertSame('10201.500', $o['contracted_annual_rent']);

        $bl = $this->fetchDataset('portfolio.buildings')->rows[0];
        $this->assertSame('850.125', $bl['contracted_monthly_rent']);
        $this->assertSame(3, $bl['active_leases']);

        $this->assertSame(['active', 'active'], array_column($this->fetchDataset('leasing.leases', ['status' => 'active'])->rows, 'status'));
        $this->assertCount(1, $this->fetchDataset('leasing.leases', ['status' => 'expiring'])->rows);
        $this->assertCount(1, $this->fetchDataset('leasing.leases', ['status' => 'expired'])->rows);
        $this->assertCount(1, $this->fetchDataset('leasing.leases', ['status' => 'upcoming'])->rows);
        $this->assertCount(5, $this->fetchDataset('leasing.leases', ['building_id' => $b->id])->rows);

        $exp = $this->fetchDataset('leasing.expiries', ['within_days' => 30])->rows;
        $this->assertCount(1, $exp);
        $this->assertSame(16, $exp[0]['days_to_expiry']);
        $this->assertFalse($exp[0]['renewed']);
    }
}
