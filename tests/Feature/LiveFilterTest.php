<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The list screens filter without reloading the page.
 *
 * They used to reload. Every search field carried
 * oninput="…form.submit()" on a 500ms debounce, so pausing mid-query
 * navigated the whole page: the browser throws keystrokes away during a
 * navigation and the re-rendered field comes back with no focus and no
 * caret. Reported as the search bar freezing after the first word.
 *
 * The contract that replaced it has three halves, and all three are pinned
 * here because any one of them silently brings the freeze back:
 *
 *   1. no filter input submits its form on input or change;
 *   2. every form marked data-live-filter names a results container that
 *      actually exists on the page it was rendered on;
 *   3. the server answers the same GET with the same container, filtered —
 *      which is what the handler swaps in.
 *
 * Filtering stays server-side either way: this is the same request the form
 * always sent. See the LIVE FILTER block in layouts/admin.blade.php.
 */
class LiveFilterTest extends TestCase
{
    use RefreshDatabase;

    /** Every screen whose search field used to reload the page. */
    public static function liveFilterScreens(): array
    {
        return [
            'buildings'       => ['buildings.index',        '#buildings-results'],
            'units'           => ['property-units.index',   '#units-results'],
            'tenants'         => ['tenants.index',          '#tenants-results'],
            'lease contracts' => ['lease-contracts.index',  '#leases-results'],
        ];
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function seedBuilding(): Building
    {
        return Building::create([
            'property_name'  => 'Marina Bay Tower',
            'property_code'  => 'MBT',
            'property_type'  => 'Residential',
            'land_lord_name' => 'Kanoo Holdings',
            'area'           => 'Seef',
        ]);
    }

    // ── 1. Nothing submits the form while you are typing ─────────────────────

    #[DataProvider('liveFilterScreens')]
    public function test_no_filter_control_reloads_the_page(string $route, string $selector): void
    {
        $this->actingAs($this->admin());
        $this->seedBuilding();

        $content = $this->get(route($route))->assertOk()->getContent();

        // The exact two shapes that caused the freeze. A select firing
        // this.form.submit() is the same navigation as the search field's
        // was — it just took one click instead of one keystroke.
        $this->assertStringNotContainsString(
            'oninput="debounceSubmit()"',
            $content,
            "[{$route}] still submits its form while the reader is typing.",
        );
        $this->assertStringNotContainsString(
            'mDebounceSubmit(',
            $content,
            "[{$route}] still submits its mobile search form while the reader is typing.",
        );

        // Scoped to the filter bar: other forms on these pages (the add
        // modals, a row's delete) submit for real and must keep doing it.
        $filterBar = $this->filterBar($content);
        $this->assertStringNotContainsString(
            'this.form.submit()',
            $filterBar,
            "[{$route}] has a filter control that reloads the page.",
        );
    }

    // ── 2. Each form points at a container that is on the page ───────────────

    #[DataProvider('liveFilterScreens')]
    public function test_the_filter_form_names_its_results_container(string $route, string $selector): void
    {
        $this->actingAs($this->admin());
        $this->seedBuilding();

        $content = $this->get(route($route))->assertOk()->getContent();

        $this->assertStringContainsString(
            'data-live-filter="'.$selector.'"',
            $content,
            "[{$route}] does not hand its results container to the live filter.",
        );

        // A selector pointing at nothing is the quiet failure: the handler
        // skips the form and the field goes back to doing nothing at all.
        $this->assertStringContainsString(
            'id="'.ltrim($selector, '#').'" data-live-results',
            $content,
            "[{$route}] names [{$selector}], which is not on the page.",
        );
    }

    public function test_every_mobile_list_screen_gets_the_same_treatment(): void
    {
        $this->actingAs($this->admin());
        $this->seedBuilding();

        $content = $this->get(route('buildings.index'))->assertOk()->getContent();

        // components/mobile-list renders the search on eleven screens, so it
        // is one fix for all of them — and one regression for all of them.
        $this->assertStringContainsString('data-live-filter="#m-list-results"', $content);
        $this->assertStringContainsString('id="m-list-results" data-live-results', $content);
    }

    // ── 3. The server answers with the container, filtered ───────────────────

    public function test_the_server_returns_the_results_container_already_filtered(): void
    {
        $this->actingAs($this->admin());

        Tenant::create(['name' => 'Muharraq Auto Care W.L.L.', 'tenant_type' => 'company']);
        Tenant::create(['name' => 'Golden Dune Interiors W.L.L.', 'tenant_type' => 'company']);

        $all = $this->get(route('tenants.index', ['view' => 'all']))->assertOk();
        $all->assertSee('Muharraq Auto Care W.L.L.');
        $all->assertSee('Golden Dune Interiors W.L.L.');

        // The request the handler actually makes.
        $hit = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get(route('tenants.index', ['view' => 'all', 'search' => 'Muharraq']))
            ->assertOk();

        // Same container, so there is something to swap in…
        $hit->assertSee('id="tenants-results" data-live-results', false);
        // …and the server did the filtering, not the browser.
        $hit->assertSee('Muharraq Auto Care W.L.L.');
        $hit->assertDontSee('Golden Dune Interiors W.L.L.');
    }

    public function test_a_search_that_matches_nothing_still_returns_the_container(): void
    {
        $this->actingAs($this->admin());
        Tenant::create(['name' => 'Muharraq Auto Care W.L.L.', 'tenant_type' => 'company']);

        // Without the container the handler has nothing to swap and falls
        // back to a full submit — the reload this change exists to remove.
        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get(route('tenants.index', ['search' => 'zzz-no-such-tenant']))
            ->assertOk()
            ->assertSee('id="tenants-results" data-live-results', false)
            ->assertDontSee('Muharraq Auto Care W.L.L.');
    }

    // ── The handler itself ───────────────────────────────────────────────────

    public function test_the_shared_handler_is_on_every_page(): void
    {
        $this->actingAs($this->admin());

        $content = $this->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('[data-live-filter]', $content);
        // Pagination and sorting are the server's; a filter change restarts
        // at page one rather than carrying ?page= onto a shorter result set.
        $this->assertStringContainsString('live-filter:updated', $content);
    }

    /** The filter form's markup, so assertions do not read the whole page. */
    private function filterBar(string $content): string
    {
        $start = strpos($content, 'data-live-filter=');
        if ($start === false) {
            return '';
        }

        $end = strpos($content, '</form>', $start);

        return substr($content, $start, $end === false ? 2000 : $end - $start);
    }
}
