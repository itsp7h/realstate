<?php

namespace Tests\Feature\GenUI\Pages;

use App\GenUI\Documents\DocumentService;
use App\GenUI\Settings;
use App\Models\GenUI\AccessToken;
use App\Models\GenUI\Display;
use App\Models\GenUI\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\GenUI\Core\DeckValidatorTest;
use Tests\Support\GenUI\UsesGenUIFixtures;
use Tests\TestCase;

class AiReportsPagesTest extends TestCase
{
    use RefreshDatabase, UsesGenUIFixtures;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget('genui.tables_ready');
        $this->useFixtureDatasets();
        $this->user = User::factory()->create(['role' => 'admin']);
        $this->actingAs($this->user);
    }

    private function report(string $title, ?User $owner = null, array $extra = []): Document
    {
        [$doc] = app(DocumentService::class)->create($owner ?? $this->user, $this->sampleReport(['meta' => ['title' => $title]]), 'mcp', 'Claude Desktop');
        if ($extra) {
            $doc->update($extra);
        }

        return $doc;
    }

    private function deck(): Document
    {
        [$doc] = app(DocumentService::class)->create($this->user, DeckValidatorTest::deck(), 'mcp');

        return $doc;
    }

    // ── library ─────────────────────────────────────────────────────────

    public function test_library_lists_only_my_documents_with_clickable_rows(): void
    {
        $mine = $this->report('Occupancy review');
        $this->report('Someone else’s', User::factory()->create(['role' => 'admin']));

        $this->get('/ai-reports')->assertOk()
            ->assertSee('Occupancy review')
            ->assertDontSee('Someone else’s')
            ->assertSee('data-href="'.route('genui.library.show', $mine).'"', false);
    }

    public function test_library_filters_search_and_sorts_on_the_server(): void
    {
        $this->report('Arrears by tenant', null, ['mode' => 'snapshot']);
        $this->report('Occupancy review', null, ['is_favorite' => true]);
        $this->deck();

        $this->get('/ai-reports?kind=deck')->assertOk()->assertSee('Five-Year Business Performance')->assertDontSee('Arrears by tenant');
        $this->get('/ai-reports?search=arrears')->assertOk()->assertSee('Arrears by tenant')->assertDontSee('Occupancy review');
        $this->get('/ai-reports?mode=snapshot')->assertOk()->assertSee('Arrears by tenant')->assertDontSee('Occupancy review');
        $this->get('/ai-reports?favorite=1')->assertOk()->assertSee('Occupancy review')->assertDontSee('Arrears by tenant');
        $this->get('/ai-reports?sort=title')->assertOk()->assertSeeInOrder(['Arrears by tenant', 'Five-Year Business Performance', 'Occupancy review']);
        $this->get('/ai-reports?search=nothing-like-this')->assertOk()->assertSee('Nothing matches these filters');
    }

    public function test_library_rejects_unknown_filter_values(): void
    {
        $this->get('/ai-reports?sort=password&kind=spreadsheet')->assertSessionHasErrors(['sort', 'kind']);
    }

    public function test_library_paginates_on_the_server(): void
    {
        foreach (range(1, 22) as $i) {
            $this->report(sprintf('Report %02d', $i));
        }

        $this->get('/ai-reports?sort=title')->assertOk()->assertSee('Report 20')->assertDontSee('Report 21');
        $this->get('/ai-reports?sort=title&page=2')->assertOk()->assertSee('Report 22')->assertDontSee('Report 03');
    }

    public function test_empty_library_points_to_connecting_an_assistant(): void
    {
        $this->get('/ai-reports')->assertOk()->assertSee('Nothing here yet')->assertSee(route('genui.connections.index'));
    }

    public function test_show_page_is_owner_only_and_lists_versions(): void
    {
        $doc = $this->report('Occupancy review');
        $this->get("/ai-reports/{$doc->id}")->assertOk()->assertSee('Occupancy review')->assertSee('Created')->assertSee('Current')
            ->assertSee('data-genui-open="'.$doc->id.'"', false);

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get("/ai-reports/{$doc->id}")->assertNotFound();
        $this->delete("/ai-reports/{$doc->id}")->assertNotFound();
        $this->assertNotNull($doc->fresh());
    }

    public function test_duplicate_favourite_and_delete(): void
    {
        $doc = $this->report('Occupancy review');

        $this->post("/ai-reports/{$doc->id}/duplicate")->assertRedirect();
        $this->assertSame(1, Document::where('title', 'Copy of Occupancy review')->count());

        $this->post("/ai-reports/{$doc->id}/favorite")->assertRedirect();
        $this->assertTrue($doc->fresh()->is_favorite);

        $this->delete("/ai-reports/{$doc->id}")->assertRedirect(route('genui.library.index'));
        $this->assertSame('archived', $doc->fresh()->status, 'delete keeps the report');
    }

    // ── history: nothing is ever erased ────────────────────────────────

    public function test_deleted_reports_are_kept_listed_under_deleted_and_restorable(): void
    {
        $doc = $this->report('Occupancy review');
        $this->delete("/ai-reports/{$doc->id}")->assertSessionHas('success');

        $fresh = $doc->fresh();
        $this->assertNotNull($fresh->archived_at);
        $this->get('/ai-reports')->assertOk()->assertDontSee('data-href="'.route('genui.library.show', $doc).'"', false);
        $this->get('/ai-reports?status=deleted')->assertOk()->assertSee('Occupancy review')->assertSee('Restore');
        $this->get('/ai-reports?status=bogus')->assertSessionHasErrors('status');
        $this->get(route('genui.library.show', $doc))->assertOk()->assertSee('Restore');

        $this->post(route('genui.library.restore', $doc))->assertRedirect(route('genui.library.show', $doc));
        $this->assertSame('saved', $doc->fresh()->status);
        $this->assertNull($doc->fresh()->archived_at);
        $this->assertDatabaseHas('genui_activity', ['action' => 'library.restore', 'document_id' => $doc->id]);
    }

    public function test_someone_else_cannot_restore_my_report(): void
    {
        $doc = $this->report('Mine');
        app(DocumentService::class)->archive($doc);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->post(route('genui.library.restore', $doc))->assertNotFound();
        $this->assertSame('archived', $doc->fresh()->status);
    }

    public function test_every_version_is_kept_and_the_version_list_pages(): void
    {
        $doc = $this->report('Occupancy review');
        $svc = app(DocumentService::class);
        for ($i = 2; $i <= 25; $i++) {
            $svc->revise($doc, $this->user, $this->sampleReport(['meta' => ['title' => "Occupancy review v{$i}"]]), $i - 1);
            $doc->refresh();
        }
        $this->assertSame(25, $doc->current_version);
        $this->assertSame(25, $doc->versions()->count(), 'no version is pruned');
        $this->get(route('genui.library.show', $doc))->assertOk()->assertSee('versions=2', false);
    }

    public function test_first_render_of_a_version_is_kept_and_can_be_reopened_as_shown(): void
    {
        $doc = $this->report('Occupancy review');
        $live = $this->getJson("/genui/documents/{$doc->id}/render")->assertOk();
        $this->getJson("/genui/documents/{$doc->id}/render")->assertOk();

        $shown = \App\Models\GenUI\Snapshot::where('document_id', $doc->id)->where('reason', 'shown')->get();
        $this->assertCount(1, $shown, 'one copy per version, taken on its first render');
        $this->assertSame($live->json('data'), $shown[0]->data);

        // The history's "as shown" button opens that copy in the report's own tab.
        $this->get(route('genui.library.show', $doc))->assertOk()
            ->assertSee(e(route('genui.library.view', [$doc, 'snapshot' => $shown[0]->id])), false);

        $again = $this->getJson("/genui/documents/{$doc->id}/render?snapshot={$shown[0]->id}")->assertOk()
            ->assertJsonPath('as_shown', true)->assertJsonPath('live', false)->assertJsonPath('snapshot', $shown[0]->id);
        $this->assertSame($live->json('data'), $again->json('data'));

        $this->getJson("/genui/documents/{$doc->id}/render?snapshot=not-a-valid-id")->assertStatus(422);
        $other = $this->report('Other');
        $this->getJson("/genui/documents/{$other->id}/render?snapshot={$shown[0]->id}")->assertNotFound();

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->getJson("/genui/documents/{$doc->id}/render?snapshot={$shown[0]->id}")->assertNotFound();
    }

    public function test_someone_viewing_a_shared_report_does_not_create_copies(): void
    {
        $doc = $this->report('Mine');
        $viewer = User::factory()->create(['role' => 'admin']);
        $this->assertNull(app(DocumentService::class)->rememberShown($doc, $viewer, ['version' => 1, 'data' => []]));
    }

    // ── connections ─────────────────────────────────────────────────────

    public function test_new_connection_key_is_shown_once_and_works(): void
    {
        $res = $this->post('/ai-reports/connections', ['name' => 'Claude on my laptop', 'expires_in_days' => 30]);
        $res->assertRedirect(route('genui.connections.index'));
        $plain = session('genui_new_token')['plain'];
        $this->assertStringStartsWith('genui_', $plain);

        $this->get('/ai-reports/connections')->assertOk()->assertSee($plain)->assertSee(url('/mcp/genui'));
        $this->get('/ai-reports/connections')->assertOk()->assertDontSee($plain)->assertSee('Claude on my laptop');

        $token = AccessToken::firstOrFail();
        $this->assertSame(hash('sha256', $plain), $token->token_hash, 'only the hash is stored');
        $this->assertEqualsWithDelta(now()->addDays(30)->timestamp, $token->expires_at->timestamp, 5);
        $this->assertNotNull(AccessToken::findActive($plain));
    }

    public function test_connection_validation_is_field_level(): void
    {
        $this->post('/ai-reports/connections', ['name' => '', 'expires_in_days' => 7])
            ->assertSessionHasErrors(['name', 'expires_in_days']);
        $this->post('/ai-reports/connections', ['name' => str_repeat('x', 61), 'expires_in_days' => 0])
            ->assertSessionHasErrors(['name']);
        $this->assertSame(0, AccessToken::count());

        $this->post('/ai-reports/connections', ['name' => 'Forever', 'expires_in_days' => 0])
            ->assertSessionHasErrors(['expires_in_days' => 'Choose 30 days, 90 days or a year.']);
        $this->assertSame(0, AccessToken::count(), 'every key expires');
    }

    public function test_a_non_admin_can_disconnect_their_own_key_but_no_one_elses(): void
    {
        // Regression: the app blocks DELETE for non-admins, so revoking used to 403 and a leaked key kept working.
        $staff = User::factory()->create(['role' => 'user']);
        [$mine, $plain] = AccessToken::issue($staff, 'Mine');
        [$theirs] = AccessToken::issue(User::factory()->create(['role' => 'user']), 'Theirs');
        $this->actingAs($staff);

        $this->get('/ai-reports/connections')->assertOk()
            ->assertSee('action="'.route('genui.connections.revoke', $mine).'"', false)
            ->assertDontSee("Everyone's active connections", false);

        $this->post("/ai-reports/connections/{$theirs->id}/revoke")->assertNotFound();
        $this->assertNull($theirs->fresh()->revoked_at);

        $this->post("/ai-reports/connections/{$mine->id}/revoke")->assertRedirect(route('genui.connections.index'));
        $this->assertNotNull($mine->fresh()->revoked_at);
        $this->assertNull(AccessToken::findActive($plain));
        $this->withHeaders(['Authorization' => "Bearer {$plain}", 'Accept' => 'application/json'])
            ->postJson('/mcp/genui', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertStatus(401);
    }

    public function test_an_admin_can_disconnect_anyones_key(): void
    {
        $owner = User::factory()->create(['role' => 'user', 'name' => 'Leaky Laptop Owner']);
        [$theirs, $plain] = AccessToken::issue($owner, 'Old laptop');

        $this->get('/ai-reports/connections')->assertOk()
            ->assertSee("Everyone's active connections", false)->assertSee('Leaky Laptop Owner')
            ->assertSee('action="'.route('genui.connections.revoke', $theirs).'"', false);

        $this->post("/ai-reports/connections/{$theirs->id}/revoke")->assertRedirect()
            ->assertSessionHas('success', 'Disconnected "Old laptop" for Leaky Laptop Owner. It stopped working immediately.');
        $this->assertNull(AccessToken::findActive($plain));
        $this->assertDatabaseHas('genui_activity', ['action' => 'token.revoke', 'user_id' => $this->user->id]);
    }

    public function test_keys_always_expire(): void
    {
        [$t] = AccessToken::issue($this->user, 'x', 0);
        $this->assertNotNull($t->expires_at);
        $this->assertTrue($t->expires_at->isFuture());
    }

    public function test_delete_is_only_offered_to_roles_that_may_delete(): void
    {
        [$doc] = app(DocumentService::class)->create($staff = User::factory()->create(['role' => 'user']), $this->sampleReport(), 'mcp');
        $this->actingAs($staff);

        $this->get(route('genui.library.show', $doc))->assertOk()->assertDontSee('value="DELETE"', false);
        $this->get('/ai-reports')->assertOk()->assertSee('Save a copy')->assertDontSee('value="DELETE"', false);
    }

    public function test_screens_show_titles_of_my_documents_only(): void
    {
        $mine = $this->report('Occupancy review');
        $theirs = $this->report('Private board pack', User::factory()->create(['role' => 'admin']));
        Display::create(['user_id' => $this->user->id, 'name' => 'Office desktop', 'secret_hash' => str_repeat('a', 64), 'last_seen_at' => now(),
            'context' => ['presentations' => [['document_id' => $mine->id], ['document_id' => $theirs->id]]]]);

        $this->get('/ai-reports/displays')->assertOk()->assertSee('Office desktop')->assertSee('Occupancy review')->assertDontSee('Private board pack');
    }

    // ── settings and access ─────────────────────────────────────────────

    public function test_settings_are_admin_only_and_reachable_while_switched_off(): void
    {
        app(Settings::class)->set(['enabled' => false]);
        $this->get('/ai-reports')->assertForbidden();
        $this->get('/ai-reports/settings')->assertOk()->assertSee('What this server can produce');

        $this->actingAs(User::factory()->create(['role' => 'user']));
        $this->get('/ai-reports/settings')->assertForbidden();
    }

    public function test_settings_update_validates_and_unticked_switches_mean_off(): void
    {
        $valid = ['enabled' => '1', 'allowed_roles' => ['admin', 'accountant'], 'export_retention_days' => 14, 'max_components' => 60, 'max_slides' => 40, 'concurrent_jobs_per_user' => 2];

        $this->put('/ai-reports/settings', ['allowed_roles' => [], 'max_slides' => 0] + $valid)
            ->assertSessionHasErrors(['allowed_roles', 'max_slides']);
        $this->put('/ai-reports/settings', ['allowed_roles' => ['root']] + $valid)->assertSessionHasErrors(['allowed_roles.0']);

        $this->put('/ai-reports/settings', $valid)->assertRedirect(route('genui.settings.edit'))->assertSessionHasNoErrors();
        $s = app(Settings::class);
        $this->assertTrue($s->get('enabled'));
        $this->assertFalse($s->get('mcp_enabled'), 'absent checkbox = off');
        $this->assertSame(['admin', 'accountant'], $s->get('allowed_roles'));
        $this->assertSame(40, $s->get('max_slides'));
        $this->assertSame(40, config('genui.limits.max_slides'), 'limits apply at once');
    }

    public function test_sidebar_shows_ai_reports_only_to_allowed_roles(): void
    {
        $this->get('/dashboard')->assertOk()->assertSee(route('genui.library.index'));

        app(Settings::class)->set(['allowed_roles' => ['admin']]);
        $this->actingAs(User::factory()->create(['role' => 'user']));
        $this->get('/dashboard')->assertOk()->assertDontSee('/ai-reports');
        $this->get('/ai-reports')->assertForbidden();
    }
}
