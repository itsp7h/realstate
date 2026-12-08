<?php

namespace Tests\Feature\GenUI\Core;

use App\GenUI\Documents\DefinitionException;
use App\GenUI\Documents\DocumentService;
use App\GenUI\Documents\VersionConflictException;
use App\Models\GenUI\Activity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GenUI\UsesGenUIFixtures;
use Tests\TestCase;

class DocumentServiceTest extends TestCase
{
    use RefreshDatabase, UsesGenUIFixtures;

    private DocumentService $docs;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useFixtureDatasets();
        $this->docs = $this->app->make(DocumentService::class);
        $this->user = User::factory()->admin()->create();
    }

    public function test_create_stores_version_one_and_audits(): void
    {
        [$doc, $result] = $this->docs->create($this->user, $this->sampleReport(), 'mcp', 'Test Client');

        $this->assertSame('report', $doc->kind);
        $this->assertSame('Business Performance Analysis', $doc->title);
        $this->assertSame(1, $doc->current_version);
        $this->assertSame('Test Client', $doc->client_name);
        $this->assertSame('grid', $this->docs->definition($doc)['layout']['type']);
        $this->assertTrue(Activity::where('action', 'document.create')->where('document_id', $doc->id)->exists());
    }

    public function test_invalid_definitions_are_never_stored(): void
    {
        $def = $this->sampleReport();
        $def['components'][1]['type'] = 'nope';

        try {
            $this->docs->create($this->user, $def);
            $this->fail('expected DefinitionException');
        } catch (DefinitionException $e) {
            $this->assertSame('unknown_component', $e->errors->all()[0]['code']);
        }
        $this->assertDatabaseCount('genui_documents', 0);
    }

    public function test_patch_keeps_unaffected_components_and_bumps_version(): void
    {
        [$doc] = $this->docs->create($this->user, $this->sampleReport());

        [, $touched] = $this->docs->patch($doc, $this->user, [
            ['op' => 'update_component', 'id' => 'trend', 'changes' => ['type' => 'bar_chart', 'props' => ['stacked' => true]]],
            ['op' => 'remove_component', 'id' => 'table'],
            ['op' => 'add_component', 'after' => 'summary', 'component' => [
                'id' => 'kpi', 'type' => 'kpi_card', 'span' => 3, 'data_ref' => 'by_building',
                'props' => ['value' => 'income', 'label' => 'Top building income', 'format' => 'money'],
            ]],
            ['op' => 'set', 'path' => 'meta.title', 'value' => 'Board view'],
        ], 1);

        $doc->refresh();
        $def = $this->docs->definition($doc);
        $this->assertSame(2, $doc->current_version);
        $this->assertSame('Board view', $doc->title);
        $this->assertSame(['summary', 'kpi', 'trend', 'split'], array_column($def['layout']['children'], 'id'));
        $this->assertSame('bar_chart', $def['layout']['children'][2]['type']);
        $this->assertSame('month', $def['layout']['children'][2]['props']['x'], 'merge keeps untouched props');
        $this->assertContains('trend', $touched);
        $this->assertSame('donut_chart', $this->docs->definition($doc, 1)['layout']['children'][2]['type'], 'history is preserved');
    }

    public function test_patch_against_a_stale_version_is_a_conflict(): void
    {
        [$doc] = $this->docs->create($this->user, $this->sampleReport());
        $this->docs->patch($doc, $this->user, [['op' => 'set', 'path' => 'meta.title', 'value' => 'A']], 1);

        $this->expectException(VersionConflictException::class);
        $this->docs->patch($doc, $this->user, [['op' => 'set', 'path' => 'meta.title', 'value' => 'B']], 1);
    }

    public function test_patch_that_breaks_the_definition_is_rejected_atomically(): void
    {
        [$doc] = $this->docs->create($this->user, $this->sampleReport());

        try {
            $this->docs->patch($doc, $this->user, [
                ['op' => 'set', 'path' => 'meta.title', 'value' => 'Changed'],
                ['op' => 'remove_binding', 'id' => 'monthly'],      // trend + table still point at it
            ], null);
            $this->fail('expected DefinitionException');
        } catch (DefinitionException $e) {
            $this->assertContains('unknown_binding', array_column($e->errors->all(), 'code'));
        }
        $this->assertSame(1, $doc->fresh()->current_version);
        $this->assertSame('Business Performance Analysis', $doc->fresh()->title);
    }

    public function test_ids_cannot_be_changed_by_set(): void
    {
        [$doc] = $this->docs->create($this->user, $this->sampleReport());
        $this->expectException(DefinitionException::class);
        $this->docs->patch($doc, $this->user, [['op' => 'set', 'path' => '@trend.id', 'value' => 'x']], null);
    }

    public function test_render_payload_resolves_data_and_errors_per_binding(): void
    {
        $def = $this->sampleReport();
        [$doc] = $this->docs->create($this->user, $def);
        $payload = $this->docs->renderPayload($doc, $this->user);

        $data = (array) $payload['data'];
        $this->assertCount(4, $data['monthly']['rows']);
        $this->assertSame('verified', $data['monthly']['meta']['provenance']);
        $this->assertSame('derived', $data['by_building']['meta']['provenance']);
        $this->assertSame('2200.300', $data['by_building']['rows'][0]['income']);

        // A user who loses access gets a per-binding error, not other people's data.
        $this->user->update(['role' => 'maintenance']);
        $data = (array) $this->docs->renderPayload($doc, $this->user->fresh())['data'];
        $this->assertSame('forbidden', $data['monthly']['meta']['error_code']);
        $this->assertSame([], $data['monthly']['rows']);
    }

    public function test_filter_overrides_requery_with_validated_params(): void
    {
        [$doc] = $this->docs->create($this->user, $this->sampleReport());
        $data = (array) $this->docs->renderPayload($doc, $this->user, null, ['monthly' => ['building' => 'Beta']], ['monthly'])['data'];

        $this->assertSame(['monthly'], array_keys($data));
        $this->assertSame(['Beta', 'Beta'], array_column($data['monthly']['rows'], 'building'));

        $data = (array) $this->docs->renderPayload($doc, $this->user, null, ['monthly' => ['year' => 'abc']], ['monthly'])['data'];
        $this->assertSame('invalid_params', $data['monthly']['meta']['error_code']);
    }

    public function test_snapshot_freezes_data_and_rechecks_access_on_open(): void
    {
        [$doc] = $this->docs->create($this->user, $this->sampleReport());
        $snap = $this->docs->snapshot($doc, $this->user);

        $this->assertSame('1000.100', $snap->data['monthly']['rows'][0]['income']);
        $this->assertTrue($this->docs->snapshotAccessible($snap, $this->user));

        $this->user->update(['role' => 'maintenance']);
        $this->assertFalse($this->docs->snapshotAccessible($snap, $this->user->fresh()));
    }

    public function test_duplicate_and_restore(): void
    {
        [$doc] = $this->docs->create($this->user, $this->sampleReport());
        $this->docs->patch($doc, $this->user, [['op' => 'remove_component', 'id' => 'table']], 1);
        $this->docs->restore($doc->fresh(), $this->user, 1);

        $doc->refresh();
        $this->assertSame(3, $doc->current_version);
        $this->assertCount(4, $this->docs->definition($doc)['layout']['children']);

        $copy = $this->docs->duplicate($doc, $this->user);
        $this->assertNotSame($doc->id, $copy->id);
        $this->assertSame('Copy of Business Performance Analysis', $copy->title);
    }

    public function test_only_the_owner_can_view(): void
    {
        [$doc] = $this->docs->create($this->user, $this->sampleReport());
        $other = User::factory()->admin()->create();

        $this->assertTrue($this->docs->canView($this->user, $doc));
        $this->assertFalse($this->docs->canView($other, $doc));
    }
}
