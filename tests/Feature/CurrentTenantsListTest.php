<?php

namespace Tests\Feature;

use App\Exports\TenantsExport;
use App\Models\Building;
use App\Models\Invoice;
use App\Models\LeaseContract;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** The tenants list opens on who lives here now; history is one choice away. */
class CurrentTenantsListTest extends TestCase
{
    use RefreshDatabase;

    private Building $building;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-30 09:00:00');
        $this->building = Building::create(['property_name' => 'Marina Bay Tower', 'property_code' => 'MBT']);

        $this->tenant('Rana Renewed', '2025-04-01', '2026-03-31');
        $this->tenant('Umar Upcoming', '2027-02-01', '2028-01-31');
        $this->tenant('Farid Former', '2025-04-01', '2026-03-31')->leaseContracts()->first()->terminate(Carbon::parse('2026-03-31'));
        $this->tenant('Lina Leaving', '2026-01-01', '2026-12-31')->leaseContracts()->first()->terminate(Carbon::parse('2027-01-31'));
        Tenant::create(['name' => 'Nora New', 'tenant_type' => 'individual']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function tenant(string $name, string $start, string $end): Tenant
    {
        $tenant = Tenant::create(['name' => $name, 'tenant_type' => 'individual']);
        LeaseContract::create([
            'date' => $start, 'lease_agreement_no' => 'LA-'.$tenant->id, 'tenant_id' => $tenant->id, 'tenant_name' => $name,
            'property_code' => 'MBT', 'property_name' => 'Marina Bay Tower', 'unit' => 'Flat '.$tenant->id,
            'lease_start_date' => $start, 'lease_end_date' => $end,
        ]);

        return $tenant;
    }

    private function names(array $query = []): array
    {
        return $this->get(route('tenants.index', $query))->assertOk()->viewData('tenants')->pluck('name')->sort()->values()->all();
    }

    public function test_it_opens_on_current_tenants_only(): void
    {
        $this->assertSame(['Lina Leaving', 'Rana Renewed', 'Umar Upcoming'], $this->names());
        $this->assertSame($this->names(), $this->names(['view' => 'nonsense']));
    }

    public function test_the_other_groups_are_one_choice_away(): void
    {
        $this->assertSame(['Farid Former'], $this->names(['view' => 'former']));
        $this->assertSame(['Nora New'], $this->names(['view' => 'none']));
        $this->assertCount(5, $this->names(['view' => 'all']));
    }

    public function test_a_tenant_moves_to_former_the_day_after_the_last_day(): void
    {
        Carbon::setTestNow('2027-01-31 09:00:00');
        $this->assertContains('Lina Leaving', $this->names());

        Carbon::setTestNow('2027-02-01 09:00:00');
        $this->assertNotContains('Lina Leaving', $this->names());
        $this->assertContains('Lina Leaving', $this->names(['view' => 'former']));
    }

    public function test_a_new_contract_brings_a_former_tenant_back(): void
    {
        $farid = Tenant::where('name', 'Farid Former')->first();
        LeaseContract::create([
            'date' => '2026-12-01', 'lease_agreement_no' => 'LA-BACK', 'tenant_id' => $farid->id, 'tenant_name' => $farid->name,
            'unit' => 'Flat 99', 'lease_start_date' => '2026-12-01', 'lease_end_date' => '2027-11-30',
        ]);

        $this->assertContains('Farid Former', $this->names());
        $this->assertSame([], $this->names(['view' => 'former']));
    }

    public function test_a_search_points_to_matches_outside_the_open_list(): void
    {
        $this->get(route('tenants.index', ['search' => 'Farid']))->assertOk()
            ->assertDontSee('Farid Former')->assertSee('1 more match outside this list');
        $this->assertSame(['Farid Former'], $this->names(['search' => 'Farid', 'view' => 'all']));
    }

    public function test_the_overdue_list_includes_people_who_left(): void
    {
        $farid = Tenant::where('name', 'Farid Former')->first();
        Invoice::create(['invoice_number' => 'INV-1', 'tenant_id' => $farid->id, 'tenant_name' => $farid->name, 'invoice_date' => '2026-03-01', 'type' => 'rent', 'amount' => 300, 'status' => 'overdue']);

        $this->assertSame(['Farid Former'], $this->names(['status' => 'overdue']));
    }

    public function test_cards_and_labels(): void
    {
        $this->get(route('tenants.index', ['view' => 'former']))
            ->assertViewHas('stats', ['current' => 3, 'individual' => 3, 'company' => 0, 'former' => 1])
            ->assertSee('Farid Former')->assertSee('>Former</span>', false);
        $this->get(route('tenants.index'))->assertSee('Upcoming');
    }

    public function test_the_export_follows_the_view_and_defaults_to_everyone(): void
    {
        $this->assertSame(['Farid Former'], (new TenantsExport(['view' => 'former']))->query()->pluck('name')->all());
        $this->assertSame(5, (new TenantsExport)->query()->count());
        $this->get(route('tenants.index'))->assertSee('view=current', false);
    }

    public function test_the_building_page_folds_former_tenants_away(): void
    {
        $this->get(route('buildings.show', $this->building))->assertOk()
            ->assertViewHas('tenants', fn ($t) => $t->pluck('name')->sort()->values()->all() === ['Lina Leaving', 'Rana Renewed', 'Umar Upcoming'])
            ->assertViewHas('formerTenants', fn ($t) => $t->pluck('name')->values()->all() === ['Farid Former'])
            ->assertSee('Former tenants (1)')->assertSee('Left 31 Mar 2026')->assertSee('From 01 Feb 2027')->assertDontSee('None active');
    }
}
