<?php

namespace Tests\Feature\GenUI\Datasets;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Datasets mirror the route gates of the pages they come from. */
class DatasetAuthorizationTest extends TestCase
{
    use BuildsRealEstateData, RefreshDatabase;

    private function allowed(string $role): array
    {
        $user = User::factory()->create(['role' => $role]);

        return array_keys($this->registry()->forUser($user));
    }

    public function test_maintenance_role_reaches_only_maintenance_and_attention(): void
    {
        $keys = $this->allowed('maintenance');
        sort($keys);
        $this->assertSame(['maintenance.requests', 'maintenance.summary', 'operations.attention'], $keys);
        foreach ($this->registry()->all() as $key => $d) {
            if (str_starts_with($key, 'finance.')) {
                $this->assertFalse($d->authorize(User::factory()->create(['role' => 'maintenance'])), $key);
            }
        }
    }

    public function test_accountant_gets_finance_but_no_portfolio_or_maintenance(): void
    {
        $keys = $this->allowed('accountant');
        foreach ($keys as $k) {
            $this->assertMatchesRegularExpression('/^(finance|operations)\./', $k);
        }
        foreach (array_keys($this->registry()->all()) as $k) {
            if (str_starts_with($k, 'finance.')) {
                $this->assertContains($k, $keys);
            }
        }
    }

    public function test_user_role_gets_accounting_but_not_reports(): void
    {
        $keys = $this->allowed('user');
        $this->assertContains('finance.invoices', $keys);
        $this->assertContains('finance.ewa_bills', $keys);
        $this->assertContains('portfolio.overview', $keys);
        $this->assertContains('maintenance.requests', $keys);
        foreach (['finance.pnl_monthly', 'finance.receivables_aging', 'finance.tenant_ledger', 'finance.vat_return', 'finance.collections'] as $k) {
            $this->assertNotContains($k, $keys);
        }
    }

    public function test_admin_gets_everything(): void
    {
        $this->assertCount(count($this->registry()->all()), $this->allowed('admin'));
    }

    public function test_attention_only_lists_items_the_role_can_open(): void
    {
        $this->makeInvoice($this->makeTenant(), now()->subDays(40)->toDateString(), 100, 0, ['status' => 'overdue']);
        $this->makeLease(null, null, now()->subYear()->toDateString(), now()->addDays(10)->toDateString());
        $this->makeRequest('open', now()->subDays(3)->toDateString());

        $keysFor = function (string $role) {
            Cache::flush();

            return array_column($this->fetchDataset('operations.attention', [], User::factory()->create(['role' => $role]))->rows, 'key');
        };

        $this->assertSame(['overdue-invoices', 'expiring-leases', 'maintenance-unassessed'], $keysFor('admin'));
        $this->assertSame(['maintenance-unassessed'], $keysFor('maintenance'));
        $this->assertSame(['overdue-invoices'], $keysFor('accountant'));
    }
}
