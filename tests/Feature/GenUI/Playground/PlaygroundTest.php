<?php

namespace Tests\Feature\GenUI\Playground;

use App\GenUI\Components\ComponentRegistry;
use App\GenUI\Documents\DocumentService;
use App\GenUI\Playground\Samples;
use App\GenUI\Playground\SyntheticData;
use App\Models\Building;
use App\Models\GenUI\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Development playground (§30, §70): admin-only, off in production by
 * default, previews with synthetic figures (never company records), and
 * every shipped sample passes the real validator.
 */
class PlaygroundTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget('genui.tables_ready');
        config(['genui.playground' => true]);
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($this->admin);
    }

    private function sample(string $key): string
    {
        return json_encode(app(Samples::class)->get($key));
    }

    // ── access ──────────────────────────────────────────────────────────

    public function test_admins_see_the_playground_with_samples_and_catalog(): void
    {
        $this->get('/ai-reports/playground')->assertOk()
            ->assertSee('Start from a sample')
            ->assertSee('Where the portfolio stands')
            ->assertSee('Reading an occupancy figure')
            ->assertSee('Components')
            ->assertSee('href="'.route('genui.playground.index').'"', false);
    }

    public function test_the_tab_shows_only_when_the_playground_is_on(): void
    {
        $this->get('/ai-reports')->assertOk()->assertSee('Playground');
        config(['genui.playground' => false]);
        $this->get('/ai-reports')->assertOk()->assertDontSee('fa-flask');
    }

    public function test_it_does_not_exist_when_switched_off(): void
    {
        config(['genui.playground' => false]);

        $this->get('/ai-reports/playground')->assertNotFound();
        $this->postJson('/ai-reports/playground/preview', ['definition' => $this->sample('report-executive')])->assertNotFound();
        $this->post('/ai-reports/playground', ['definition' => $this->sample('report-executive')])->assertNotFound();
        $this->assertSame(0, Document::count());
    }

    public function test_it_is_off_by_default_in_production(): void
    {
        $saved = [$_SERVER['APP_ENV'] ?? null, $_ENV['APP_ENV'] ?? null, $_SERVER['GENUI_PLAYGROUND'] ?? null, $_ENV['GENUI_PLAYGROUND'] ?? null];
        try {
            $_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'production';
            unset($_SERVER['GENUI_PLAYGROUND'], $_ENV['GENUI_PLAYGROUND']);
            $this->assertFalse((require config_path('genui.php'))['playground']);

            $_SERVER['GENUI_PLAYGROUND'] = $_ENV['GENUI_PLAYGROUND'] = 'true';
            $this->assertTrue((require config_path('genui.php'))['playground'], 'an owner can switch it on deliberately');
        } finally {
            foreach ([['APP_ENV', 0, 1], ['GENUI_PLAYGROUND', 2, 3]] as [$k, $s, $e]) {
                $saved[$s] === null ? (function () use ($k) {
                    unset($_SERVER[$k]);
                })() : $_SERVER[$k] = $saved[$s];
                $saved[$e] === null ? (function () use ($k) {
                    unset($_ENV[$k]);
                })() : $_ENV[$k] = $saved[$e];
            }
        }
    }

    public function test_non_admins_are_refused(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'user']));

        $this->get('/ai-reports/playground')->assertForbidden();
        $this->postJson('/ai-reports/playground/preview', ['definition' => $this->sample('report-executive')])->assertForbidden();
    }

    public function test_guests_are_sent_to_login(): void
    {
        auth()->logout();
        $this->get('/ai-reports/playground')->assertRedirect('/login');
    }

    // ── catalog filters (server-side) ───────────────────────────────────

    public function test_catalog_is_filtered_and_paginated_on_the_server(): void
    {
        $this->get('/ai-reports/playground?search=funnel')->assertOk()
            ->assertSee('funnel_chart')->assertDontSee('waterfall_chart')
            ->assertSee('Showing <strong>1–1</strong> of <strong>1</strong>', false);

        $this->get('/ai-reports/playground?context=slide&category=narrative')->assertOk()
            ->assertSee('presentation_title')->assertDontSee('<code class="gxp-type">kpi_grid</code>', false);

        $all = $this->get('/ai-reports/playground')->assertOk();
        $all->assertSee('of <strong>'.count(app(ComponentRegistry::class)->all()).'</strong>', false);
        $this->get('/ai-reports/playground?page=2')->assertOk()->assertSee('Showing <strong>13–24</strong>', false);
    }

    public function test_catalog_rows_open_the_component_details(): void
    {
        $this->get('/ai-reports/playground?search=donut')->assertOk()
            ->assertSee('data-href="'.e(route('genui.playground.index', ['search' => 'donut', 'component' => 'donut_chart'])).'#catalog"', false);

        $this->get('/ai-reports/playground?component=donut_chart')->assertOk()
            ->assertSee('Settings')->assertSee('See it in')
            ->assertSee('Twelve months of income'); // the financial deck uses a donut
    }

    public function test_bad_filters_are_refused_with_field_messages(): void
    {
        $this->get('/ai-reports/playground?context=poster')->assertSessionHasErrors(['context' => 'Choose reports or slides.']);
        $this->get('/ai-reports/playground?component=nope')->assertSessionHasErrors('component');
        $this->get('/ai-reports/playground?sample=../../.env')->assertSessionHasErrors('sample');
        $this->get('/ai-reports/playground?search='.str_repeat('a', 81))->assertSessionHasErrors('search');
    }

    public function test_a_sample_loads_into_the_editor(): void
    {
        $this->get('/ai-reports/playground?sample=deck-technical')->assertOk()
            ->assertSee('How the figures are produced')
            ->assertSee('&quot;kind&quot;: &quot;deck&quot;', false)
            ->assertSee('aria-current="true"', false);
    }

    // ── preview ─────────────────────────────────────────────────────────

    public function test_preview_returns_a_render_payload_with_synthetic_figures_only(): void
    {
        Building::create(['property_name' => 'Zebrafinch Private Tower', 'property_code' => 'ZPT-1']);

        $res = $this->postJson('/ai-reports/playground/preview', ['definition' => $this->sample('deck-technical')])->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('kind', 'deck')
            ->assertJsonPath('payload.synthetic', true)
            ->assertJsonPath('payload.data.buildings.meta.provenance', 'synthetic')
            ->assertJsonPath('payload.data.buildings.meta.source', SyntheticData::SOURCE);

        $this->assertStringNotContainsString('Zebrafinch', $res->getContent(), 'no company records in a preview');
        $this->assertStringContainsString('Sample Plaza', $res->getContent());
        $this->assertSame(12, count($res->json('payload.data.monthly.rows')), 'monthly data gets a year of months');
        $this->assertSame(0, Document::count(), 'previewing saves nothing');
    }

    public function test_synthetic_rows_are_internally_consistent(): void
    {
        $data = $this->postJson('/ai-reports/playground/preview', ['definition' => $this->sample('deck-technical')])->json('payload.data');

        foreach ($data['buildings']['rows'] as $row) {
            $this->assertLessThanOrEqual($row['units'], $row['occupied_units']);
            $this->assertSame($row['units'] - $row['occupied_units'], $row['vacant_units']);
        }
        foreach ($data['monthly']['rows'] as $row) {
            $this->assertEqualsWithDelta($row['income'] - $row['expenses'], $row['profit'], 0.001);
        }
        $names = array_column($data['buildings']['rows'], 'building');
        $this->assertSame($names, array_unique($names), 'no building listed twice');
        $this->assertArrayHasKey('column_totals', $data['buildings']['meta'], 'tables page locally with exact totals');
    }

    public function test_the_synthetic_income_statement_has_named_lines_that_add_up(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $rows = app(SyntheticData::class)->resolve(['pnl' => ['dataset' => 'finance.pnl_statement']], $user)['pnl']['rows'];

        $by = fn (string $section, string $type) => array_values(array_filter($rows, fn ($r) => $r['section'] === $section && $r['row_type'] === $type));
        $revenue = array_sum(array_column($by('revenue', 'line'), 'amount'));
        $expenses = array_sum(array_column($by('expenses', 'line'), 'amount'));

        $this->assertContains('Rent collected', array_column($rows, 'line'));
        $this->assertEquals($revenue, $by('revenue', 'subtotal')[0]['amount']);
        $this->assertEquals($expenses, $by('expenses', 'subtotal')[0]['amount']);
        $this->assertEquals($revenue - $expenses, $by('total', 'total')[0]['amount']);
    }

    public function test_synthetic_ageing_has_real_buckets_and_shares_that_add_up(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $rows = app(SyntheticData::class)->resolve(['a' => ['dataset' => 'finance.receivables_aging']], $user)['a']['rows'];

        $this->assertSame('Not yet due', $rows[0]['bucket_label']);
        $this->assertEqualsWithDelta(100, array_sum(array_column($rows, 'share_pct')), 0.5);
    }

    public function test_synthetic_leases_end_after_they_start(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $rows = app(SyntheticData::class)->resolve(['l' => ['dataset' => 'leasing.leases']], $user)['l']['rows'];

        foreach ($rows as $row) {
            $this->assertGreaterThan($row['start_date'], $row['end_date']);
        }
    }

    public function test_synthetic_figures_are_stable(): void
    {
        $a = $this->postJson('/ai-reports/playground/preview', ['definition' => $this->sample('report-financial')])->json('payload.data');
        $b = $this->postJson('/ai-reports/playground/preview', ['definition' => $this->sample('report-financial')])->json('payload.data');

        $strip = fn ($d) => array_map(fn ($f) => $f['rows'], $d);
        $this->assertSame($strip($a), $strip($b));
    }

    public function test_preview_reports_definition_errors_by_path(): void
    {
        $def = app(Samples::class)->get('report-executive');
        $def['presentation']['profile'] = 'neon';

        $res = $this->postJson('/ai-reports/playground/preview', ['definition' => json_encode($def)])->assertStatus(422)
            ->assertJsonPath('valid', false)
            ->assertJsonMissingPath('payload');
        $this->assertSame('The definition has 1 problem.', $res->json('message'));
        $this->assertNotEmpty(array_filter($res->json('errors'), fn ($e) => str_contains($e['path'], 'profile')));
    }

    public function test_preview_refuses_bad_envelopes_with_field_messages(): void
    {
        $this->postJson('/ai-reports/playground/preview', [])->assertStatus(422)
            ->assertJsonValidationErrors(['definition' => 'Paste a report or presentation definition, or load a sample.']);
        $this->postJson('/ai-reports/playground/preview', ['definition' => '{"kind": "report",'])->assertStatus(422)
            ->assertJsonValidationErrors(['definition' => 'This is not valid JSON. Check for a missing comma, quote or bracket.']);
        $this->postJson('/ai-reports/playground/preview', ['definition' => '{"x":"'.str_repeat('a', 262145).'"}'])->assertStatus(422)
            ->assertJsonValidationErrors(['definition' => 'The definition is larger than 256 KB.']);
        $this->postJson('/ai-reports/playground/preview', ['definition' => '[1,2]'])->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'type');
    }

    public function test_a_dataset_the_role_cannot_read_is_not_faked_either(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $frames = app(SyntheticData::class)->resolve(['x' => ['dataset' => 'finance.pnl_monthly']], $user);

        $this->assertSame('forbidden', $frames['x']['meta']['error_code'] ?? null);
        $this->assertSame([], $frames['x']['rows'] ?? []);
    }

    // ── save ────────────────────────────────────────────────────────────

    public function test_saving_puts_it_in_the_library(): void
    {
        $this->post('/ai-reports/playground', ['definition' => $this->sample('report-operations')])
            ->assertRedirect()
            ->assertSessionHas('success');

        $doc = Document::sole();
        $this->assertSame('playground', $doc->origin);
        $this->assertSame($this->admin->id, $doc->user_id);
        $this->assertSame('report', $doc->kind);
    }

    public function test_an_invalid_definition_is_not_saved(): void
    {
        $def = app(Samples::class)->get('deck-financial');
        $def['slides'][0]['elements'][0]['type'] = 'hologram';

        $this->from('/ai-reports/playground')->post('/ai-reports/playground', ['definition' => json_encode($def)])
            ->assertRedirect('/ai-reports/playground')
            ->assertSessionHasErrors('definition');
        $this->post('/ai-reports/playground', ['definition' => 'not json'])->assertSessionHasErrors('definition');
        $this->assertSame(0, Document::count());
    }

    // ── samples ─────────────────────────────────────────────────────────

    public function test_every_sample_passes_the_real_validator(): void
    {
        $samples = app(Samples::class)->all();
        $this->assertGreaterThanOrEqual(8, count($samples));

        foreach (array_keys($samples) as $key) {
            $def = app(Samples::class)->get($key);
            $result = app(DocumentService::class)->validate(DocumentService::kindOf($def), $def, $this->admin);
            $this->assertTrue($result->valid(), "{$key}: ".json_encode($result->errors->all()));
        }
    }

    public function test_the_four_presentations_share_one_dataset_but_not_one_layout(): void
    {
        $decks = array_filter(app(Samples::class)->all(), fn ($s) => $s['kind'] === 'deck');
        $this->assertCount(4, $decks);

        $shared = array_intersect(...array_values(array_map(fn ($s) => $s['datasets'], $decks)));
        $this->assertContains('finance.pnl_monthly', $shared);

        $compositions = array_map(fn ($s) => implode(',', $s['components']), $decks);
        $this->assertCount(4, array_unique($compositions), 'each deck is composed differently');
        $profiles = array_map(fn ($k) => app(Samples::class)->get($k)['design']['profile'], array_keys($decks));
        $this->assertCount(4, array_unique($profiles));
    }

    public function test_samples_include_narration_notes_and_arabic(): void
    {
        $edu = app(Samples::class)->get('deck-educational');
        $this->assertNotEmpty(array_filter($edu['slides'], fn ($s) => isset($s['narration']['ar'])));
        $this->assertNotEmpty(array_filter($edu['slides'], fn ($s) => ! empty($s['notes'])));
        $this->assertSame('ar', app(Samples::class)->all()['report-arabic']['language']);
    }

    public function test_sample_keys_cannot_escape_the_folder(): void
    {
        $this->assertNull(app(Samples::class)->get('../../composer'));
        $this->assertNull(app(Samples::class)->get('missing'));
    }
}
