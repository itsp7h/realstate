<?php

namespace Tests\Feature\GenUI\Display;

use App\GenUI\Display\DisplayService;
use App\GenUI\Documents\DocumentService;
use App\Models\GenUI\Display;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GenUI\UsesGenUIFixtures;
use Tests\TestCase;

class DisplayEndpointsTest extends TestCase
{
    use RefreshDatabase, UsesGenUIFixtures;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useFixtureDatasets();
        $this->user = User::factory()->create(['role' => 'admin']);
        $this->actingAs($this->user);
    }

    private function register(array $body = []): array
    {
        return $this->postJson('/genui/displays', $body + ['device' => 'desktop', 'client' => 'Mozilla/5.0 Chrome/140'])->assertCreated()->json();
    }

    public function test_register_poll_ack_flow(): void
    {
        $reg = $this->register();
        $this->assertSame('Desktop · Chrome', $reg['display']['name']);
        $display = Display::findOrFail($reg['display']['id']);
        [$doc] = app(DocumentService::class)->create($this->user, $this->sampleReport(), 'mcp');
        $event = app(DisplayService::class)->dispatch($display, 'present', ['view' => 'live'], $doc, 1);

        $poll = $this->withHeaders(['X-GenUI-Display-Secret' => $reg['secret']])
            ->postJson("/genui/displays/{$display->id}/poll", ['after' => 0])->assertOk();
        $this->assertSame($event->seq, $poll->json('events.0.seq'));
        $this->assertSame('delivered', $event->fresh()->status);
        $poll->assertHeader('Cache-Control', 'no-store, private');

        $this->withHeaders(['X-GenUI-Display-Secret' => $reg['secret']])
            ->postJson("/genui/displays/{$display->id}/ack", ['seq' => $event->seq, 'state' => 'rendered'])
            ->assertOk()->assertJson(['status' => 'rendered']);

        // Out-of-order "received" after "rendered" is ignored.
        $this->withHeaders(['X-GenUI-Display-Secret' => $reg['secret']])
            ->postJson("/genui/displays/{$display->id}/ack", ['seq' => $event->seq, 'state' => 'received'])
            ->assertJson(['status' => 'rendered']);
    }

    public function test_wrong_secret_or_other_user_gets_404(): void
    {
        $reg = $this->register();
        $id = $reg['display']['id'];

        $this->withHeaders(['X-GenUI-Display-Secret' => 'wrong'])->postJson("/genui/displays/{$id}/poll", ['after' => 0])->assertNotFound();
        $this->postJson("/genui/displays/{$id}/poll", ['after' => 0])->assertNotFound();

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->withHeaders(['X-GenUI-Display-Secret' => $reg['secret']])->postJson("/genui/displays/{$id}/poll", ['after' => 0])->assertNotFound();
    }

    public function test_validation_errors_are_field_level(): void
    {
        $this->postJson('/genui/displays', ['device' => 'toaster', 'viewport_w' => -1])
            ->assertStatus(422)->assertJsonValidationErrors(['device', 'viewport_w']);

        $reg = $this->register();
        $this->withHeaders(['X-GenUI-Display-Secret' => $reg['secret']])
            ->postJson("/genui/displays/{$reg['display']['id']}/ack", ['seq' => 1, 'state' => 'done'])
            ->assertStatus(422)->assertJsonValidationErrors(['state']);
    }

    public function test_failure_ack_stores_diagnostics_for_the_ai(): void
    {
        $reg = $this->register();
        $display = Display::findOrFail($reg['display']['id']);
        $event = app(DisplayService::class)->dispatch($display, 'present');

        $this->withHeaders(['X-GenUI-Display-Secret' => $reg['secret']])->postJson("/genui/displays/{$display->id}/ack", [
            'seq' => $event->seq, 'state' => 'failed', 'diagnostics' => [['component' => 'trend', 'level' => 'error', 'message' => 'Unknown column']],
        ])->assertOk();

        $described = DisplayService::describe($event->fresh());
        $this->assertSame('failed', $described['delivery']);
        $this->assertSame('Unknown column', $described['diagnostics'][0]['message']);
    }

    public function test_close_and_default_handling(): void
    {
        $a = $this->register();
        $b = $this->register(['name' => 'Boardroom TV', 'device' => 'tv']);
        $svc = app(DisplayService::class);
        $this->assertSame($a['display']['id'], $svc->resolveTarget($this->user, null)->id);
        $this->assertSame($b['display']['id'], $svc->resolveTarget($this->user, 'boardroom tv')->id);

        $this->withHeaders(['X-GenUI-Display-Secret' => $a['secret']])
            ->postJson("/genui/displays/{$a['display']['id']}/close")->assertOk();
        $this->assertSame($b['display']['id'], $svc->resolveTarget($this->user, null)->id);
        $this->getJson('/genui/displays')->assertOk()->assertJsonCount(1, 'displays');
    }

    public function test_guests_cannot_reach_display_endpoints(): void
    {
        auth()->logout();
        $this->postJson('/genui/displays', [])->assertStatus(401);
    }

    public function test_undelivered_events_expire_on_prune(): void
    {
        $reg = $this->register();
        $display = Display::findOrFail($reg['display']['id']);
        $event = app(DisplayService::class)->dispatch($display, 'present');
        $event->update(['expires_at' => now()->subMinute()]);

        app(DisplayService::class)->prune();
        $this->assertSame('expired', $event->fresh()->status);
        $this->assertSame('expired', DisplayService::describe($event->fresh())['delivery']);
    }
}
