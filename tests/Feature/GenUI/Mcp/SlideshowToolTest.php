<?php

namespace Tests\Feature\GenUI\Mcp;

use App\GenUI\Display\DisplayService;
use App\Models\GenUI\AccessToken;
use App\Models\GenUI\Display;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\GenUI\Core\DeckValidatorTest;
use Tests\Support\GenUI\UsesGenUIFixtures;
use Tests\TestCase;

class SlideshowToolTest extends TestCase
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

    /** @return array{0: bool, 1: array} */
    private function tool(string $tool, array $args = []): array
    {
        $result = $this->withHeaders(['Accept' => 'application/json, text/event-stream', 'Authorization' => 'Bearer '.$this->token])
            ->postJson('/mcp/genui', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $args]])
            ->assertOk()->json('result');

        return [(bool) ($result['isError'] ?? false), $result['structuredContent'] ?? json_decode($result['content'][0]['text'] ?? '{}', true)];
    }

    private function display(): Display
    {
        [$display] = app(DisplayService::class)->register($this->user, ['name' => 'Boardroom screen']);

        return $display;
    }

    private function deckId(): string
    {
        [$err, $out] = $this->tool('genui_present', ['definition' => DeckValidatorTest::deck(), 'wait' => false]);
        $this->assertFalse($err, json_encode($out));

        return $out['document_id'];
    }

    public function test_tool_is_listed(): void
    {
        $names = array_column($this->withHeaders(['Accept' => 'application/json, text/event-stream', 'Authorization' => 'Bearer '.$this->token])
            ->postJson('/mcp/genui', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->json('result.tools'), 'name');

        $this->assertContains('genui_slideshow', $names);
    }

    public function test_goto_dispatches_a_slideshow_event_to_the_display_showing_the_deck(): void
    {
        $display = $this->display();
        $id = $this->deckId();

        [$err, $out] = $this->tool('genui_slideshow', ['action' => 'goto', 'document_id' => $id, 'slide_id' => 'trend']);

        $this->assertFalse($err, json_encode($out));
        $this->assertSame('Boardroom screen', $out['display']);
        $event = $display->events()->latest('seq')->first();
        $this->assertSame('slideshow', $event->type);
        $this->assertSame(['action' => 'goto', 'slide_id' => 'trend'], $event->payload);
        $this->assertSame($id, $event->document_id);
    }

    public function test_start_at_a_slide_reports_true_delivery_state(): void
    {
        $display = $this->display();
        $id = $this->deckId();

        [, $out] = $this->tool('genui_slideshow', ['action' => 'start', 'document_id' => $id, 'index' => 2]);
        $this->assertNotSame('rendered', $out['delivery'], 'nothing has acknowledged it yet');

        $event = $display->events()->latest('seq')->first();
        app(DisplayService::class)->ack($display, $event->seq, 'rendered');
        [, $status] = $this->tool('genui_status', ['document_id' => $id]);
        $this->assertSame('rendered', $status['recent_display_events'][0]['delivery']);
    }

    public function test_unknown_slides_and_missing_targets_are_refused(): void
    {
        $this->display();
        $id = $this->deckId();

        [$err, $out] = $this->tool('genui_slideshow', ['action' => 'goto', 'document_id' => $id, 'slide_id' => 'nope']);
        $this->assertTrue($err);
        $this->assertSame('unknown_slide', $out['error']);
        $this->assertSame(['opening', 'trend'], array_column($out['slides'], 'id'));

        [$err, $out] = $this->tool('genui_slideshow', ['action' => 'goto', 'document_id' => $id, 'index' => 9]);
        $this->assertSame('unknown_slide', $out['error']);

        [$err, $out] = $this->tool('genui_slideshow', ['action' => 'goto', 'document_id' => $id]);
        $this->assertSame('invalid_arguments', $out['error']);

        [$err, $out] = $this->tool('genui_slideshow', ['action' => 'start', 'document_id' => $id, 'index' => 5]);
        $this->assertSame('unknown_slide', $out['error']);
    }

    public function test_reports_are_not_slideshows(): void
    {
        [, $report] = $this->tool('genui_present', ['definition' => $this->sampleReport(), 'wait' => false]);

        [$err, $out] = $this->tool('genui_slideshow', ['action' => 'next', 'document_id' => $report['document_id']]);

        $this->assertTrue($err);
        $this->assertSame('wrong_kind', $out['error']);
    }

    public function test_without_a_display_nothing_is_sent(): void
    {
        $id = $this->deckId();

        [$err, $out] = $this->tool('genui_slideshow', ['action' => 'next', 'document_id' => $id]);

        $this->assertFalse($err);
        $this->assertSame('no_display', $out['delivery']);
    }

    public function test_other_users_decks_are_invisible(): void
    {
        $id = $this->deckId();
        $other = User::factory()->create(['role' => 'admin']);
        [, $this->token] = AccessToken::issue($other, 'Other');

        [$err, $out] = $this->tool('genui_slideshow', ['action' => 'next', 'document_id' => $id]);

        $this->assertTrue($err);
        $this->assertSame('not_found', $out['error']);
    }
}
