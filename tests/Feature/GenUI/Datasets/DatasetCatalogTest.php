<?php

namespace Tests\Feature\GenUI\Datasets;

use App\GenUI\Adapters\RealEstate\RealEstateDatasets;
use App\GenUI\Data\Column;
use App\GenUI\Data\Dataset;
use App\GenUI\Data\Decimal;
use App\GenUI\Schema\Errors;
use App\Models\BuildingImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Every registered dataset resolves, keeps its column contract, and survives an empty database. */
class DatasetCatalogTest extends TestCase
{
    use BuildsRealEstateData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    /** Minimal params satisfying each dataset's required list. */
    private function defaults(Dataset $d, int $tenantId = 1): array
    {
        $p = [];
        foreach ($d->params()->requiredKeys() as $k) {
            $p[$k] = match ($k) {
                'tenant_id' => $tenantId,
                default => $this->fail("No default for required param {$k} on {$d->key()}"),
            };
        }

        return $p;
    }

    public function test_registry_holds_every_class_with_unique_well_formed_keys(): void
    {
        $all = $this->registry()->all();
        $this->assertCount(count(RealEstateDatasets::classes()), $all);
        $this->assertGreaterThanOrEqual(20, count($all));

        foreach ($all as $key => $d) {
            $this->assertMatchesRegularExpression('/^[a-z]+\.[a-z0-9_]+$/', $key);
            $this->assertContains($d->area(), ['portfolio', 'accounting', 'maintenance', 'reports', 'admin', 'any'], $key);
            $this->assertNotEmpty($d->description(), $key);
            $this->assertNotEmpty($d->calculation(), "{$key} needs a calculation note");
            $keys = array_map(fn (Column $c) => $c->key, $d->columns());
            $this->assertSame($keys, array_unique($keys), "{$key} has duplicate columns");
            foreach ($d->columns() as $c) {
                if ($c->type === 'money') {
                    $this->assertSame('BHD', $c->currency, "{$key}.{$c->key}");
                    $this->assertSame(3, $c->scale(), "{$key}.{$c->key}");
                }
            }
            // Discovery must serialise.
            $this->assertIsArray($d->describe());
            foreach ($d->exampleParams() as $k => $v) {
                $this->assertArrayHasKey($k, $d->params()->properties(), "{$key} example param {$k} is not declared");
            }
        }
    }

    public function test_every_dataset_resolves_with_defaults_on_seeded_data(): void
    {
        $seed = $this->seedPortfolio();
        $admin = User::factory()->admin()->create();

        foreach ($this->registry()->all() as $key => $d) {
            $frame = $this->fetchDataset($key, $this->defaults($d, $seed['t']->id), $admin);
            $expected = array_map(fn (Column $c) => $c->key, $d->columns());
            $this->assertSame($expected, $frame->keys(), $key);
            foreach ($frame->rows as $row) {
                $this->assertSame($expected, array_keys($row), $key);
                foreach ($d->columns() as $c) {
                    $v = $row[$c->key];
                    if ($v !== null && in_array($c->type, ['money', 'decimal', 'percent'], true)) {
                        $this->assertIsString($v, "{$key}.{$c->key}");
                        $this->assertMatchesRegularExpression('/^-?\d+(\.\d+)?$/', $v, "{$key}.{$c->key}");
                    }
                    if ($v !== null && $c->type === 'date') {
                        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $v, "{$key}.{$c->key}");
                    }
                }
            }
            $this->assertSame($key, $frame->meta['dataset']);
            $this->assertSame('verified', $frame->meta['provenance']);
            $this->assertNotEmpty($frame->meta['calculation']);
            $this->assertIsArray($frame->toArray());
        }
    }

    public function test_seeded_portfolio_shows_up_where_expected(): void
    {
        $seed = $this->seedPortfolio();

        $this->assertCount(1, $this->fetchDataset('portfolio.buildings')->rows);
        $this->assertCount(2, $this->fetchDataset('portfolio.units')->rows);
        $this->assertCount(1, $this->fetchDataset('portfolio.units', ['status' => 'vacant'])->rows);
        $this->assertCount(1, $this->fetchDataset('leasing.leases', ['status' => 'active'])->rows);
        $this->assertCount(1, $this->fetchDataset('leasing.tenants')->rows);
        $this->assertCount(1, $this->fetchDataset('leasing.tenant_profile', ['tenant_id' => $seed['t']->id])->rows);
        $this->assertCount(1, $this->fetchDataset('maintenance.requests', ['open_only' => true])->rows);
        $this->assertCount(1, $this->fetchDataset('portfolio.assets')->rows);
        $this->assertSame('building-image:'.BuildingImage::first()->id, $this->fetchDataset('portfolio.assets')->rows[0]['asset_id']);
        $this->assertCount(2, $this->fetchDataset('finance.payments')->rows);
        $this->assertCount(2, $this->fetchDataset('finance.collections')->rows);
    }

    public function test_every_dataset_returns_empty_or_zero_on_an_empty_database(): void
    {
        $admin = User::factory()->admin()->create();

        foreach ($this->registry()->all() as $key => $d) {
            $frame = $this->fetchDataset($key, $this->defaults($d, 999), $admin);
            foreach ($frame->rows as $row) {
                foreach ($d->columns() as $c) {
                    if ($c->isNumeric() && $row[$c->key] !== null && ! in_array($c->key, ['sort_order', 'month_number'], true)) {
                        $this->assertSame(0, Decimal::cmp($row[$c->key], 0), "{$key}.{$c->key} should be zero on an empty database");
                    }
                }
            }
        }

        $this->assertSame([], $this->fetchDataset('portfolio.buildings')->rows);
        $this->assertSame([], $this->fetchDataset('finance.outstanding_by_tenant')->rows);
        $this->assertSame([], $this->fetchDataset('finance.tenant_ledger', ['tenant_id' => 999])->rows);
        $this->assertSame([], $this->fetchDataset('operations.attention')->rows);

        $overview = $this->fetchDataset('portfolio.overview')->rows[0];
        $this->assertSame(0, $overview['units']);
        $this->assertSame('0.0', $overview['occupancy_pct']);
        $this->assertSame('0.000', $overview['contracted_annual_rent']);

        $aging = $this->fetchDataset('finance.receivables_aging')->rows;
        $this->assertSame(['lt60', 'b60_120', 'gt120'], array_column($aging, 'bucket'));
        $this->assertSame(['0.000', '0.000', '0.000'], array_column($aging, 'amount'));
    }

    public function test_required_params_are_enforced(): void
    {
        foreach (['leasing.tenant_profile', 'finance.tenant_ledger', 'finance.rent_schedule'] as $key) {
            $errors = new Errors;
            $this->dataset($key)->params()->validate([], '', $errors);
            $this->assertTrue($errors->has('required', 'tenant_id'), "{$key} must require tenant_id");
        }

        $errors = new Errors;
        $this->dataset('leasing.tenant_profile')->params()->validate(['tenant_id' => 0], '', $errors);
        $this->assertTrue($errors->has('minimum'));
    }

    public function test_params_reject_bad_values(): void
    {
        $cases = [
            ['leasing.leases', ['status' => 'live'], 'enum'],
            ['finance.invoices', ['date_from' => '08/12/2026'], 'format'],
            ['finance.pnl_monthly', ['year' => 1999], 'minimum'],
            ['finance.pnl_monthly', ['yaer' => 2026], 'unknown_property'],
            ['portfolio.units', ['building_id' => 'one'], 'type'],
        ];
        foreach ($cases as [$key, $params, $code]) {
            $errors = new Errors;
            $this->dataset($key)->params()->validate($params, '', $errors);
            $this->assertFalse($errors->isEmpty(), "{$key} accepted ".json_encode($params));
            $codes = array_column($errors->all(), 'code');
            $this->assertContains($code, $codes, "{$key}: expected {$code}");
        }
    }
}
