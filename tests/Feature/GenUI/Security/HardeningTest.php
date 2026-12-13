<?php

namespace Tests\Feature\GenUI\Security;

use App\GenUI\Components\ComponentRegistry;
use App\GenUI\Display\DisplayService;
use App\GenUI\Documents\DefinitionException;
use App\GenUI\Documents\DocumentService;
use App\GenUI\Settings;
use App\Models\GenUI\AccessToken;
use App\Models\GenUI\Activity;
use App\Models\GenUI\Document;
use App\Models\GenUI\Export;
use App\Models\GenUI\Snapshot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\GenUI\Core\DeckValidatorTest;
use Tests\Support\GenUI\UsesGenUIFixtures;
use Tests\TestCase;

/**
 * Fixes from the GenUI security review (M14): resource caps so one user or
 * assistant cannot take every PHP worker or fill the disk, retention that is
 * actually enforced, admin switches that actually switch, and scoped roles
 * that can reach the module their settings allow.
 */
class HardeningTest extends TestCase
{
    use RefreshDatabase, UsesGenUIFixtures;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Cache::forget('genui.tables_ready');
        config(['genui.jobs.driver' => 'sync']);
        $this->useFixtureDatasets();
        $this->user = User::factory()->create(['role' => 'admin']);
        $this->actingAs($this->user);
    }

    private function report()
    {
        return app(DocumentService::class)->create($this->user, $this->sampleReport(), 'mcp')[0];
    }

    // ── worker exhaustion (finding 3) ───────────────────────────────────

    public function test_rendered_exports_are_capped_server_wide(): void
    {
        Cache::put('genui.capabilities', ['node' => 'v22', 'chromium' => '/x/chrome', 'playwright' => true, 'pptxgenjs' => true, 'ffmpeg' => null, 'ffprobe' => null, 'tts' => []], 300);
        config(['genui.limits.concurrent_render_jobs' => 2]);
        $doc = $this->report();
        foreach ([User::factory()->create(), User::factory()->create()] as $other) {
            Export::create(['document_id' => $doc->id, 'user_id' => $other->id, 'version' => 1, 'format' => 'pdf', 'status' => 'running']);
        }

        $this->postJson("/genui/documents/{$doc->id}/exports", ['format' => 'pdf'])
            ->assertStatus(429)->assertHeader('Retry-After')->assertJsonPath('code', 'server_busy');
        // Light formats are not held back by the render cap.
        $this->postJson("/genui/documents/{$doc->id}/exports", ['format' => 'data_csv'])->assertStatus(202);
    }

    public function test_waiting_for_a_browser_is_capped_server_wide(): void
    {
        $display = app(DisplayService::class)->register($this->user, ['name' => 'Desk'])[0];
        $doc = $this->report();
        $event = app(DisplayService::class)->dispatch($display, 'present', [], $doc, 1);
        config(['genui.display.ack_wait_seconds' => 3, 'genui.display.max_concurrent_waits' => 1]);

        $held = Cache::lock('genui:wait-slot:0', 10);
        $this->assertTrue($held->get());
        $t = microtime(true);
        app(DisplayService::class)->awaitOutcome($event);
        $this->assertLessThan(0.5, microtime(true) - $t, 'no free slot: return at once instead of holding a worker');
        $held->release();

        $t = microtime(true);
        app(DisplayService::class)->awaitOutcome($event, 0.6);
        $this->assertGreaterThanOrEqual(0.5, microtime(true) - $t, 'a free slot waits as before');
        $this->assertTrue(Cache::lock('genui:wait-slot:0', 1)->get(), 'the slot is released afterwards');
    }

    public function test_documents_per_user_are_capped(): void
    {
        config(['genui.limits.max_documents_per_user' => 2]);
        $this->report();
        $this->report();

        try {
            $this->report();
            $this->fail('the third document should be refused');
        } catch (DefinitionException $e) {
            $this->assertSame('quota', $e->errors->all()[0]['code']);
        }
        // Someone else is unaffected.
        app(DocumentService::class)->create(User::factory()->create(['role' => 'admin']), $this->sampleReport(), 'mcp');
        $this->assertSame(3, Document::count());
    }

    // ── retention (finding 4) ───────────────────────────────────────────

    public function test_prune_removes_expired_exports_their_snapshots_and_old_activity(): void
    {
        $doc = $this->report();
        $svc = app(DocumentService::class);
        $old = $svc->snapshot($doc, $this->user, null, 'export');
        $kept = $svc->snapshot($doc, $this->user, null, 'manual');
        Snapshot::whereKey([$old->id, $kept->id])->update(['created_at' => now()->subDays(60)]);
        Storage::disk('local')->put('genui/exports/x/old.pdf', '%PDF');
        $export = Export::create(['document_id' => $doc->id, 'user_id' => $this->user->id, 'snapshot_id' => $old->id, 'version' => 1,
            'format' => 'pdf', 'status' => 'done', 'path' => 'genui/exports/x/old.pdf', 'expires_at' => now()->subDay()]);
        Activity::create(['channel' => 'web', 'action' => 'old.thing'])->forceFill(['created_at' => now()->subDays(400)])->save();
        Activity::create(['channel' => 'web', 'action' => 'new.thing']);

        $this->artisan('genui:prune')->assertSuccessful();

        $this->assertSame('expired', $export->fresh()->status);
        Storage::disk('local')->assertMissing('genui/exports/x/old.pdf');
        $this->assertNull(Snapshot::find($old->id), 'an export-only snapshot goes with its export');
        $this->assertNotNull(Snapshot::find($kept->id), 'a snapshot kept on purpose stays');
        $this->assertFalse(Activity::where('action', 'old.thing')->exists());
        $this->assertTrue(Activity::where('action', 'new.thing')->exists());
    }

    public function test_prune_is_scheduled_daily(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('genui:prune')->assertSuccessful();
    }

    public function test_an_expired_download_is_refused_even_before_prune_runs(): void
    {
        $doc = $this->report();
        Storage::disk('local')->put('genui/exports/y/a.csv', 'a,b');
        $export = Export::create(['document_id' => $doc->id, 'user_id' => $this->user->id, 'version' => 1, 'format' => 'data_csv',
            'status' => 'done', 'path' => 'genui/exports/y/a.csv', 'filename' => 'a.csv', 'mime' => 'text/csv', 'expires_at' => now()->subMinute()]);

        $this->get("/genui/exports/{$export->id}/download")->assertStatus(410);
        $export->update(['expires_at' => now()->addDay()]);
        $this->get("/genui/exports/{$export->id}/download")->assertOk();
    }

    // ── admin switches (finding 5) ──────────────────────────────────────

    public function test_presentations_switched_off_are_refused_not_just_hidden(): void
    {
        app(Settings::class)->set(['presentations_enabled' => false]);

        $result = app(DocumentService::class)->validate('deck', DeckValidatorTest::deck(), $this->user);
        $this->assertFalse($result->valid());
        $this->assertTrue($result->errors->has('presentations_disabled'));
        $this->assertTrue(app(DocumentService::class)->validate('report', $this->sampleReport(), $this->user)->valid());
    }

    public function test_disabled_component_categories_are_refused(): void
    {
        $def = $this->sampleReport();
        $category = app(ComponentRegistry::class)->get(ComponentRegistry::typesIn($def)[0])->category;
        app(Settings::class)->set(['disabled_component_categories' => [$category]]);

        $result = app(DocumentService::class)->validate('report', $def, $this->user);
        $this->assertTrue($result->errors->has('component_disabled'));
    }

    // ── scoped roles (review note) ──────────────────────────────────────

    public function test_accountants_and_maintenance_reach_ai_reports_when_allowed(): void
    {
        foreach (['accountant', 'maintenance'] as $role) {
            $u = User::factory()->create(['role' => $role]);
            $this->actingAs($u);

            $this->get('/ai-reports')->assertOk();
            $this->post('/ai-reports/connections', ['name' => "{$role} laptop", 'expires_in_days' => 30])->assertRedirect();
            $token = AccessToken::where('user_id', $u->id)->sole();
            $this->post("/ai-reports/connections/{$token->id}/revoke")->assertRedirect();
            $this->assertNotNull($token->fresh()->revoked_at);

            $this->get('/ai-reports/settings')->assertForbidden();
            $this->get('/buildings')->assertForbidden(); // still confined everywhere else
        }
    }
}
