<?php

namespace Tests\Feature\GenUI\Pages;

use App\GenUI\Display\DisplayService;
use App\GenUI\Documents\DocumentService;
use App\Models\GenUI\Document;
use App\Models\GenUI\Snapshot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Support\GenUI\UsesGenUIFixtures;
use Tests\TestCase;

/** A report on its own browser tab: /ai-reports/{document}/view. */
class ReportPageTest extends TestCase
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

    private function report(?User $owner = null): Document
    {
        [$doc] = app(DocumentService::class)->create($owner ?? $this->user, $this->sampleReport(['meta' => ['title' => 'Rent roll, December']]), 'mcp', 'Claude');

        return $doc;
    }

    public function test_the_owner_gets_the_report_page_with_what_to_open(): void
    {
        $doc = $this->report();

        $this->get(route('genui.library.view', [$doc, 'version' => 1, 'view' => 'a4', 'opened' => 'abc123']))
            ->assertOk()
            ->assertSee('name="genui-page"', false)
            ->assertSee('content="'.$doc->id.'"', false)
            ->assertSee('data-version="1"', false)
            ->assertSee('data-view="a4"', false)
            ->assertSee('<title>Rent roll, December', false);
    }

    public function test_with_no_options_it_opens_the_current_version_live(): void
    {
        $html = $this->get(route('genui.library.view', $this->report()))->assertOk()->getContent();

        $this->assertStringNotContainsString('data-version=', $html);
        $this->assertStringNotContainsString('data-view=', $html);
        $this->assertStringNotContainsString('data-snapshot=', $html);
    }

    public function test_someone_elses_report_is_not_found(): void
    {
        $doc = $this->report(User::factory()->create(['role' => 'admin']));

        $this->get(route('genui.library.view', $doc))->assertNotFound();
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $doc = $this->report();
        auth()->logout();

        $this->get(route('genui.library.view', $doc))->assertRedirect(route('login'));
    }

    public function test_options_are_validated_field_by_field(): void
    {
        $doc = $this->report();

        $this->getJson(route('genui.library.view', [$doc, 'version' => 9]))
            ->assertStatus(422)->assertJsonValidationErrors(['version' => 'That version of the report does not exist yet.']);
        $this->getJson(route('genui.library.view', [$doc, 'version' => 'two']))
            ->assertStatus(422)->assertJsonValidationErrors('version');
        $this->getJson(route('genui.library.view', [$doc, 'view' => 'cinema']))
            ->assertStatus(422)->assertJsonValidationErrors(['view' => 'The view must be live, a4, slides or player.']);
        $this->getJson(route('genui.library.view', [$doc, 'snapshot' => 'short']))
            ->assertStatus(422)->assertJsonValidationErrors('snapshot');
        $this->getJson(route('genui.library.view', [$doc, 'opened' => '<script>']))
            ->assertStatus(422)->assertJsonValidationErrors('opened');

        // A browser (not JSON) is sent back with the errors rather than shown a blank page.
        $this->from(route('genui.library.show', $doc))
            ->get(route('genui.library.view', [$doc, 'view' => 'cinema']))
            ->assertRedirect(route('genui.library.show', $doc))
            ->assertSessionHasErrors('view');
    }

    public function test_a_snapshot_must_belong_to_this_report(): void
    {
        $doc = $this->report();
        $other = $this->report();
        $snap = Snapshot::create([
            'document_id' => $other->id, 'version' => 1, 'reason' => 'shown',
            'data' => [], 'data_hash' => sha1('[]'), 'data_as_of' => now(),
        ]);

        $this->get(route('genui.library.view', [$doc, 'snapshot' => $snap->id]))->assertNotFound();
        $this->get(route('genui.library.view', [$other, 'snapshot' => $snap->id]))
            ->assertOk()->assertSee('data-snapshot="'.$snap->id.'"', false);
    }

    public function test_the_library_opens_reports_in_their_own_tab(): void
    {
        $doc = $this->report();
        $tab = 'target="genui-'.$doc->id.'"';

        $this->get(route('genui.library.show', $doc))->assertOk()
            ->assertSee(route('genui.library.view', $doc), false)->assertSee($tab, false);
        $this->get(route('genui.library.index'))->assertOk()
            ->assertSee(route('genui.library.view', $doc), false)->assertSee($tab, false);
    }

    public function test_a_report_tab_registers_as_a_display_that_is_never_the_default(): void
    {
        // Even as the only open tab, a report tab does not become where new reports go by default.
        $this->postJson(route('genui.displays.register'), ['name' => 'Report: Rent roll', 'make_default' => false])
            ->assertCreated()->assertJsonPath('display.name', 'Report: Rent roll')->assertJsonPath('display.is_default', false);
        $this->postJson(route('genui.displays.register'), ['name' => 'Office desktop'])
            ->assertCreated()->assertJsonPath('display.is_default', true);
        $this->postJson(route('genui.displays.register'), ['make_default' => 'sometimes'])
            ->assertStatus(422)->assertJsonValidationErrors('make_default');

        $this->assertSame('Office desktop', app(DisplayService::class)->resolveTarget($this->user, null)->name);
    }
}
