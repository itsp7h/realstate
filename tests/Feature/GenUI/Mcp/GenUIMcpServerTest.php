<?php

namespace Tests\Feature\GenUI\Mcp;

use App\GenUI\Display\DisplayService;
use App\GenUI\Documents\DocumentService;
use App\GenUI\Settings;
use App\Http\Middleware\AuthenticateGenUIToken;
use App\Models\GenUI\AccessToken;
use App\Models\GenUI\Activity;
use App\Models\GenUI\Display;
use App\Models\GenUI\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\GenUI\UsesGenUIFixtures;
use Tests\TestCase;

class GenUIMcpServerTest extends TestCase
{
    use RefreshDatabase, UsesGenUIFixtures;

    private User $user;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        config(['genui.display.ack_wait_seconds' => 0]);
        $this->useFixtureDatasets();
        $this->user = User::factory()->create(['role' => 'admin']);
        [, $this->token] = AccessToken::issue($this->user, 'Claude Desktop');
    }

    private function rpc(string $method, array $params = [], ?string $token = null): TestResponse
    {
        return $this->withHeaders([
            'Accept' => 'application/json, text/event-stream',
            'Authorization' => 'Bearer '.($token ?? $this->token),
        ])->postJson('/mcp/genui', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params]);
    }

    /** @return array{0: bool, 1: array} [isError, decoded payload] */
    private function tool(string $tool, array $args = []): array
    {
        $res = $this->rpc('tools/call', ['name' => $tool, 'arguments' => $args])->assertOk();
        $result = $res->json('result');
        $payload = $result['structuredContent'] ?? json_decode($result['content'][0]['text'] ?? '{}', true);

        return [(bool) ($result['isError'] ?? false), $payload];
    }

    private function onlineDisplay(?User $user = null): Display
    {
        [$display] = app(DisplayService::class)->register($user ?? $this->user, ['name' => 'Office desktop']);

        return $display;
    }

    public function test_rejects_missing_invalid_and_revoked_tokens(): void
    {
        $this->rpc('tools/list', [], 'nope')->assertStatus(401);
        $this->withHeaders(['Accept' => 'application/json'])->postJson('/mcp/genui', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertStatus(401);

        [$model, $plain] = AccessToken::issue($this->user, 'old');
        $model->update(['revoked_at' => now()]);
        $this->rpc('tools/list', [], $plain)->assertStatus(401);
        $this->assertTrue(Activity::where('action', 'mcp.auth_failed')->exists());
    }

    public function test_a_flood_of_bad_keys_is_refused_without_growing_the_audit_log(): void
    {
        $max = AuthenticateGenUIToken::MAX_FAILURES;
        for ($i = 0; $i < $max; $i++) {
            $this->rpc('tools/list', [], "guess-{$i}")->assertStatus(401);
        }
        $this->rpc('tools/list', [], 'one-more')->assertStatus(429)->assertHeader('Retry-After');
        $this->assertSame(1, Activity::where('action', 'mcp.auth_failed')->count(), 'one audit row per address per window');

        // A different address is unaffected, and so is a valid key from that address.
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.8.7'])->rpc('tools/list', [], 'nope')->assertStatus(401);
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.8.7'])->rpc('tools/list')->assertOk();
    }

    public function test_role_without_genui_access_is_refused(): void
    {
        $maint = User::factory()->create(['role' => 'maintenance']);
        [, $plain] = AccessToken::issue($maint, 'x');
        config(['genui.roles' => ['admin']]);
        app(Settings::class)->set(['allowed_roles' => ['admin']]);

        $this->rpc('tools/list', [], $plain)->assertStatus(403);
    }

    public function test_tools_list_exposes_dsl_schemas(): void
    {
        $tools = collect($this->rpc('tools/list')->assertOk()->json('result.tools'))->keyBy('name');

        foreach (['genui_capabilities', 'genui_component_specs', 'genui_schema', 'genui_datasets', 'genui_query_data', 'genui_validate',
            'genui_present', 'genui_update', 'genui_display_control', 'genui_displays', 'genui_status', 'genui_library'] as $name) {
            $this->assertTrue($tools->has($name), "missing {$name}");
        }
        $present = $tools['genui_present']['inputSchema'];
        $this->assertSame('object', $present['type']);
        $this->assertFalse($present['additionalProperties']);
        $this->assertSame(['live', 'a4', 'slides', 'player'], $present['properties']['view']['enum']);
    }

    public function test_capabilities_lists_components_datasets_and_truthful_formats(): void
    {
        [$err, $out] = $this->tool('genui_capabilities', ['sections' => ['overview', 'datasets', 'formats']]);
        $this->assertFalse($err, json_encode($out));
        $this->assertTrue($out['ok']);
        $this->assertContains('test.monthly', array_column($out['datasets'], 'key'));
        $this->assertFalse($out['export_formats']['video_mp4']['available']);
    }

    public function test_invalid_arguments_return_field_level_errors(): void
    {
        [$err, $out] = $this->tool('genui_present', ['definition' => ['title' => 'x'], 'view' => 'cinema']);
        $this->assertTrue($err);
        $this->assertSame('invalid_arguments', $out['error']);
        $this->assertContains('view', array_column($out['errors'], 'path'));
    }

    public function test_invalid_definition_is_not_saved(): void
    {
        $bad = $this->sampleReport();
        $bad['components'][1]['props']['x'] = 'mnth';
        [$err, $out] = $this->tool('genui_present', ['definition' => $bad]);

        $this->assertTrue($err);
        $this->assertSame('invalid_definition', $out['error']);
        $this->assertNotEmpty($out['errors']);
        $this->assertSame(0, Document::count());
    }

    public function test_present_without_display_saves_and_reports_no_display(): void
    {
        [$err, $out] = $this->tool('genui_present', ['definition' => $this->sampleReport()]);

        $this->assertFalse($err, json_encode($out));
        $this->assertSame('no_display', $out['delivery']);
        $this->assertTrue($out['created']);
        $this->assertSame(1, $out['version']);
        $this->assertSame($this->user->id, Document::findOrFail($out['document_id'])->user_id);
    }

    public function test_present_reports_true_delivery_state_through_the_lifecycle(): void
    {
        $display = $this->onlineDisplay();
        [, $out] = $this->tool('genui_present', ['definition' => $this->sampleReport(), 'wait' => false]);
        $this->assertSame('accepted', $out['delivery']);
        $this->assertSame('Office desktop', $out['display']['name']);

        $svc = app(DisplayService::class);
        $polled = $svc->poll($display, 0);
        $this->assertSame('present', $polled['events'][0]['type']);
        $this->assertSame($out['document_id'], $polled['events'][0]['document_id']);

        [, $status] = $this->tool('genui_status', ['document_id' => $out['document_id']]);
        $this->assertSame('delivered', $status['recent_display_events'][0]['delivery']);

        $svc->ack($display, $out['event_seq'], 'rendered');
        [, $status] = $this->tool('genui_status', ['document_id' => $out['document_id']]);
        $this->assertSame('rendered', $status['recent_display_events'][0]['delivery']);
    }

    public function test_presenting_a_report_again_goes_to_the_tab_already_showing_it(): void
    {
        $svc = app(DisplayService::class);
        $desk = $this->onlineDisplay();
        [, $first] = $this->tool('genui_present', ['definition' => $this->sampleReport(), 'wait' => false]);
        $this->assertSame('Office desktop', $first['display']['name']);
        $polled = $svc->poll($desk, 0);
        // The browser opens the report in its own tab and needs its title for the "Open report" card.
        $this->assertSame($first['title'], $polled['events'][0]['payload']['title']);

        // The report's own tab registers and says it is showing the report.
        [$tab] = $svc->register($this->user, ['name' => 'Report: sample', 'make_default' => false]);
        $svc->poll($tab, 0, ['context' => ['presentations' => [['document_id' => $first['document_id'], 'version' => 1]]]]);

        [, $again] = $this->tool('genui_present', ['document_id' => $first['document_id'], 'wait' => false]);
        $this->assertSame('Report: sample', $again['display']['name']);

        // Naming a display still wins, and a different report still goes to the default display.
        [, $named] = $this->tool('genui_present', ['document_id' => $first['document_id'], 'display' => 'Office desktop', 'wait' => false]);
        $this->assertSame('Office desktop', $named['display']['name']);
        [, $other] = $this->tool('genui_present', ['definition' => $this->sampleReport(), 'wait' => false]);
        $this->assertSame('Office desktop', $other['display']['name']);
    }

    public function test_update_with_operations_bumps_version_and_pushes_to_showing_display(): void
    {
        $display = $this->onlineDisplay();
        [, $out] = $this->tool('genui_present', ['definition' => $this->sampleReport(), 'wait' => false]);
        $id = $out['document_id'];
        app(DisplayService::class)->poll($display, 0, ['context' => ['presentations' => [['document_id' => $id, 'version' => 1]]]]);

        [$err, $upd] = $this->tool('genui_update', ['document_id' => $id, 'base_version' => 1, 'operations' => [
            ['op' => 'set', 'path' => 'meta.title', 'value' => 'Q1 Performance'],
            ['op' => 'update_component', 'id' => 'trend', 'changes' => ['title' => 'Income trend', 'props' => ['smooth' => true]]],
        ]]);
        $this->assertFalse($err, json_encode($upd));
        $this->assertSame(2, $upd['version']);
        $this->assertCount(1, $upd['displays_updated']);
        $this->assertSame('Q1 Performance', Document::find($id)->title);

        // Stale base version → conflict.
        [$err, $conflict] = $this->tool('genui_update', ['document_id' => $id, 'base_version' => 1, 'operations' => [['op' => 'set', 'path' => 'meta.title', 'value' => 'x']]]);
        $this->assertTrue($err);
        $this->assertSame('version_conflict', $conflict['error']);
        $this->assertSame(2, $conflict['current_version']);
    }

    public function test_documents_of_other_users_are_invisible(): void
    {
        $other = User::factory()->create(['role' => 'admin']);
        [$doc] = app(DocumentService::class)->create($other, $this->sampleReport(), 'mcp');

        foreach ([['genui_status', ['document_id' => $doc->id]], ['genui_library', ['action' => 'get', 'document_id' => $doc->id]],
            ['genui_present', ['document_id' => $doc->id]], ['genui_update', ['document_id' => $doc->id, 'definition' => $this->sampleReport()]]] as [$tool, $args]) {
            [$err, $out] = $this->tool($tool, $args);
            $this->assertTrue($err, $tool);
            $this->assertSame('not_found', $out['error'], $tool);
        }
    }

    public function test_cannot_present_to_another_users_display(): void
    {
        $other = User::factory()->create(['role' => 'admin']);
        $theirs = $this->onlineDisplay($other);
        [, $out] = $this->tool('genui_present', ['definition' => $this->sampleReport(), 'display' => $theirs->id]);

        $this->assertSame('no_display', $out['delivery']);
        $this->assertSame(0, $theirs->events()->count());
    }

    public function test_display_control_highlight_and_validation(): void
    {
        $display = $this->onlineDisplay();
        [, $out] = $this->tool('genui_present', ['definition' => $this->sampleReport(), 'wait' => false]);
        app(DisplayService::class)->poll($display, 0, ['context' => ['presentations' => [['document_id' => $out['document_id']]]]]);

        [$err, $bad] = $this->tool('genui_display_control', ['action' => 'highlight', 'document_id' => $out['document_id']]);
        $this->assertTrue($err);
        $this->assertSame('invalid_arguments', $bad['error']);

        [$err, $ok] = $this->tool('genui_display_control', ['action' => 'highlight', 'document_id' => $out['document_id'], 'component_id' => 'trend']);
        $this->assertFalse($err, json_encode($ok));
        $event = $display->events()->latest('seq')->first();
        $this->assertSame('highlight', $event->type);
        $this->assertSame('trend', $event->payload['component_id']);
    }

    public function test_displays_reports_context_and_library_round_trip(): void
    {
        $display = $this->onlineDisplay();
        [, $out] = $this->tool('genui_present', ['definition' => $this->sampleReport(), 'wait' => false]);
        $id = $out['document_id'];
        app(DisplayService::class)->poll($display, 0, ['context' => [
            'presentations' => [['document_id' => $id, 'focused' => 'trend']],
            'interactions' => [['type' => 'drill', 'target' => 'split', 'value' => 'Alpha']],
        ]]);

        [, $list] = $this->tool('genui_displays', ['action' => 'list']);
        $this->assertSame('Business Performance Analysis', $list['displays'][0]['showing'][0]['title']);
        $this->assertSame('Alpha', $list['displays'][0]['recent_interactions'][0]['value']);

        [, $saved] = $this->tool('genui_library', ['action' => 'save', 'document_id' => $id, 'tags' => ['q1'], 'favorite' => true]);
        $this->assertTrue($saved['document']['is_favorite'] ?? Document::find($id)->is_favorite);

        [, $listed] = $this->tool('genui_library', ['action' => 'list', 'favorite' => true]);
        $this->assertCount(1, $listed['documents']);

        [, $got] = $this->tool('genui_library', ['action' => 'get', 'document_id' => $id, 'include_data' => true]);
        $this->assertArrayHasKey('monthly', $got['data']);
        $this->assertNotEmpty($got['data']['monthly']['rows']);

        [, $dup] = $this->tool('genui_library', ['action' => 'duplicate', 'document_id' => $id]);
        $this->assertNotSame($id, $dup['document_id']);

        [, $del] = $this->tool('genui_library', ['action' => 'delete', 'document_id' => $id]);
        $this->assertTrue($del['deleted']);
        $this->assertTrue($del['kept']);
        $this->assertSame('archived', Document::find($id)->status, 'the assistant cannot erase a report');
        $this->assertDatabaseHas('genui_activity', ['action' => 'library.delete', 'document_id' => $id]);

        [, $active] = $this->tool('genui_library', ['action' => 'list']);
        $this->assertNotContains($id, array_column($active['documents'], 'id'));
        [, $deleted] = $this->tool('genui_library', ['action' => 'list', 'deleted' => true]);
        $this->assertSame([$id], array_column($deleted['documents'], 'id'));

        [, $back] = $this->tool('genui_library', ['action' => 'undelete', 'document_id' => $id]);
        $this->assertFalse($back['deleted']);
        $this->assertSame('saved', Document::find($id)->status);
    }

    public function test_history_lists_the_as_shown_copy_and_present_can_reopen_it(): void
    {
        $display = $this->onlineDisplay();
        [, $made] = $this->tool('genui_present', ['definition' => $this->sampleReport(), 'wait' => false]);
        $id = $made['document_id'];

        [, $before] = $this->tool('genui_library', ['action' => 'history', 'document_id' => $id]);
        $this->assertNull($before['versions'][0]['as_shown']);

        $this->getJson("/genui/documents/{$id}/render")->assertOk();
        [, $hist] = $this->tool('genui_library', ['action' => 'history', 'document_id' => $id]);
        $snap = $hist['versions'][0]['as_shown']['snapshot_id'];
        $this->assertNotEmpty($snap);

        [$err, $shown] = $this->tool('genui_present', ['document_id' => $id, 'snapshot_id' => $snap, 'wait' => false]);
        $this->assertFalse($err, json_encode($shown));
        $this->assertArrayHasKey('as_shown_on', $shown);
        $ev = $display->events()->latest('seq')->first();
        $this->assertSame('present', $ev->type);
        $this->assertSame($snap, $ev->payload['snapshot']);

        [, $other] = $this->tool('genui_present', ['definition' => $this->sampleReport(), 'wait' => false]);
        [$err] = $this->tool('genui_present', ['document_id' => $other['document_id'], 'snapshot_id' => $snap, 'wait' => false]);
        $this->assertTrue($err, 'a snapshot of another report is refused');
    }

    public function test_query_data_respects_role_areas(): void
    {
        $maint = User::factory()->create(['role' => 'maintenance']);
        app(Settings::class)->set(['allowed_roles' => ['admin', 'maintenance']]);
        [, $plain] = AccessToken::issue($maint, 'x');

        $res = $this->rpc('tools/call', ['name' => 'genui_query_data', 'arguments' => ['dataset' => 'test.monthly']], $plain)->assertOk();
        $this->assertTrue($res->json('result.isError'));
        $this->assertStringContainsString('dataset', strtolower(json_encode($res->json('result'))));
    }

    public function test_every_call_is_audited(): void
    {
        $this->tool('genui_capabilities');
        $this->assertTrue(Activity::where('action', 'mcp.genui_capabilities')->where('user_id', $this->user->id)->exists());
    }
}
