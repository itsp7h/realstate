<?php

namespace Tests\Feature\GenUI\Mcp;

use App\GenUI\Settings;
use App\Models\GenUI\AccessToken;
use App\Models\GenUI\Activity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;
use Laravel\Passport\RefreshToken;
use Laravel\Passport\Token;
use Tests\Support\GenUI\UsesGenUIFixtures;
use Tests\TestCase;

/**
 * Connecting an AI client by URL alone: OAuth discovery, dynamic client
 * registration, the consent screen, PKCE token exchange, and the MCP endpoint
 * accepting the resulting token, plus disconnecting it again.
 */
class McpOAuthTest extends TestCase
{
    use RefreshDatabase, UsesGenUIFixtures;

    private const CALLBACK = 'https://claude.ai/api/mcp/auth_callback';

    private static ?string $keyDir = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useFixtureDatasets();

        // One throwaway key pair per run, never the server's storage/ keys.
        if (self::$keyDir === null) {
            self::$keyDir = sys_get_temp_dir().'/genui-oauth-test-keys-'.getmypid();
            @mkdir(self::$keyDir, 0700, true);
            Passport::loadKeysFrom(self::$keyDir);
            Artisan::call('passport:keys', ['--force' => true, '--length' => 2048]);
        }
        Passport::loadKeysFrom(self::$keyDir);
    }

    // ── helpers ────────────────────────────────────────────────────────────

    private function register(string $redirect = self::CALLBACK, string $name = 'Claude'): TestResponse
    {
        return $this->postJson('/oauth/register', ['client_name' => $name, 'redirect_uris' => [$redirect]]);
    }

    /** @return array{0: string, 1: string} [verifier, query string for /oauth/authorize] */
    private function authorizeQuery(string $clientId, string $redirect = self::CALLBACK, ?string $scope = 'mcp:use'): array
    {
        $verifier = Str::random(64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        return [$verifier, http_build_query(array_filter([
            'client_id' => $clientId,
            'redirect_uri' => $redirect,
            'response_type' => 'code',
            'scope' => $scope,
            'state' => 'st-123',
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ], fn ($v) => $v !== null))];
    }

    /** Runs the whole browser half as $user and returns the token response. */
    private function connect(User $user, ?string $scope = 'mcp:use'): array
    {
        $clientId = $this->register()->assertCreated()->json('client_id');
        [$verifier, $query] = $this->authorizeQuery($clientId, scope: $scope);

        $page = $this->actingAs($user)->get('/oauth/authorize?'.$query)->assertOk();
        $authToken = $this->hiddenAuthToken($page);

        $redirect = $this->post('/oauth/authorize', ['auth_token' => $authToken])->assertRedirect();
        $location = $redirect->headers->get('Location');
        $this->assertStringStartsWith(self::CALLBACK.'?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $params);
        $this->assertSame('st-123', $params['state']);

        $tokens = $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'redirect_uri' => self::CALLBACK,
            'code_verifier' => $verifier,
            'code' => $params['code'],
        ])->assertOk()->json();

        return $tokens + ['client_id' => $clientId];
    }

    private function hiddenAuthToken(TestResponse $page): string
    {
        $this->assertSame(1, preg_match('/name="auth_token" value="([^"]+)"/', $page->getContent(), $m), 'consent page carries the auth token');

        return $m[1];
    }

    private function mcp(string $bearer, string $method = 'tools/list'): TestResponse
    {
        // A fresh request each time: no session user carried over from the consent screen.
        $this->app['auth']->forgetGuards();

        return $this->withHeaders([
            'Accept' => 'application/json, text/event-stream',
            'Authorization' => 'Bearer '.$bearer,
        ])->postJson('/mcp/genui', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => []]);
    }

    // ── discovery ──────────────────────────────────────────────────────────

    public function test_the_mcp_endpoint_points_unauthenticated_clients_at_its_oauth_metadata(): void
    {
        $res = $this->mcp('');
        $res->assertStatus(401);
        $this->assertStringContainsString(
            'resource_metadata="'.url('/.well-known/oauth-protected-resource/mcp/genui').'"',
            (string) $res->headers->get('WWW-Authenticate')
        );

        $this->getJson('/.well-known/oauth-protected-resource/mcp/genui')->assertOk()
            ->assertJsonPath('resource', url('/mcp/genui'))
            ->assertJsonPath('authorization_servers.0', url('/'))
            ->assertJsonPath('scopes_supported', ['mcp:use']);

        $this->getJson('/.well-known/oauth-authorization-server')->assertOk()
            ->assertJsonPath('authorization_endpoint', url('/oauth/authorize'))
            ->assertJsonPath('token_endpoint', url('/oauth/token'))
            ->assertJsonPath('registration_endpoint', url('/oauth/register'))
            ->assertJsonPath('code_challenge_methods_supported', ['S256']);
    }

    // ── registration ───────────────────────────────────────────────────────

    public function test_claude_and_local_clients_may_register_but_other_sites_may_not(): void
    {
        $this->register()->assertCreated()->assertJsonPath('token_endpoint_auth_method', 'none');
        $this->register('https://claude.com/api/mcp/auth_callback')->assertCreated();
        $this->register('http://localhost:33418/callback', 'Claude Code')->assertCreated();
        $this->register('http://127.0.0.1:6274/oauth/callback')->assertCreated();
        // ChatGPT's custom MCP connectors ("Some app settings were rejected" when refused).
        $this->register('https://chatgpt.com/connector_platform_oauth_redirect', 'ChatGPT')->assertCreated();
        $this->register('https://chat.openai.com/aip/g-123/oauth/callback', 'ChatGPT')->assertCreated();
        $this->register('https://chatgpt.com.evil.example/cb')->assertStatus(400);

        $this->register('https://evil.example/callback')->assertStatus(400)->assertJsonPath('error', 'invalid_redirect_uri');
        // A look-alike host that merely starts with an allowed name.
        $this->register('https://claude.ai.evil.example/cb')->assertStatus(400);
        $this->postJson('/oauth/register', ['client_name' => 'x'])->assertStatus(400)->assertJsonPath('error', 'invalid_redirect_uri');
        $this->postJson('/oauth/register', ['client_name' => str_repeat('x', 300), 'redirect_uris' => [self::CALLBACK]])
            ->assertStatus(400)->assertJsonPath('error', 'invalid_client_metadata');
    }

    public function test_registration_is_rate_limited_per_address(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->register()->assertCreated();
        }
        $this->register()->assertStatus(429);
    }

    public function test_extra_redirect_domains_come_from_configuration(): void
    {
        config(['mcp.redirect_domains' => ['https://chat.example.com']]);
        $this->register('https://chat.example.com/cb')->assertCreated();
        $this->register(self::CALLBACK)->assertStatus(400);
    }

    // ── consent screen ─────────────────────────────────────────────────────

    public function test_a_signed_out_visitor_is_sent_to_sign_in_first(): void
    {
        $clientId = $this->register()->json('client_id');
        [, $query] = $this->authorizeQuery($clientId);
        auth()->logout(); // the base TestCase signs every test in

        $this->get('/oauth/authorize?'.$query)->assertRedirect(route('login'));
    }

    public function test_the_consent_screen_names_the_app_the_person_and_where_it_returns(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'name' => 'Mona Admin', 'email' => 'mona@example.com']);
        $clientId = $this->register(name: 'Claude <b>')->json('client_id');
        [, $query] = $this->authorizeQuery($clientId);

        $this->actingAs($user)->get('/oauth/authorize?'.$query)->assertOk()
            ->assertSee('Allow Claude &lt;b&gt; to use your account?', false)
            ->assertSee('Mona Admin')
            ->assertSee('mona@example.com')
            ->assertSee('claude.ai')
            ->assertSee('Allow access')
            ->assertSee('Change or delete any building, unit, tenant, lease or accounting record');
    }

    public function test_a_role_without_ai_reports_is_told_so_and_offered_only_the_way_back(): void
    {
        app(Settings::class)->set(['allowed_roles' => ['admin']]);
        $user = User::factory()->create(['role' => 'user']);
        $clientId = $this->register()->json('client_id');
        [, $query] = $this->authorizeQuery($clientId);

        $this->actingAs($user)->get('/oauth/authorize?'.$query)->assertOk()
            ->assertSee("AI reports aren't switched on for your account", false)
            ->assertSee('Go back to Claude')
            ->assertDontSee('Allow access');
    }

    public function test_any_role_can_cancel_and_the_app_is_told_access_was_denied(): void
    {
        // Non-admins may not send DELETE anywhere else in the app; cancelling consent is a DELETE.
        $user = User::factory()->create(['role' => 'user']);
        $clientId = $this->register()->json('client_id');
        [, $query] = $this->authorizeQuery($clientId);
        $authToken = $this->hiddenAuthToken($this->actingAs($user)->get('/oauth/authorize?'.$query));

        $res = $this->delete('/oauth/authorize', ['auth_token' => $authToken])->assertRedirect();
        $this->assertStringStartsWith(self::CALLBACK.'?', $res->headers->get('Location'));
        $this->assertStringContainsString('error=access_denied', $res->headers->get('Location'));
        $this->assertSame(0, Token::count());
    }

    public function test_a_confined_role_can_reach_the_consent_screen(): void
    {
        $user = User::factory()->create(['role' => 'maintenance']);
        $clientId = $this->register()->json('client_id');
        [, $query] = $this->authorizeQuery($clientId);

        $this->actingAs($user)->get('/oauth/authorize?'.$query)->assertOk()->assertSee('Allow access');
    }

    public function test_the_unused_device_code_pages_are_not_found(): void
    {
        $this->actingAs(User::factory()->create())->get('/oauth/device')->assertNotFound();
    }

    // ── tokens on the MCP endpoint ─────────────────────────────────────────

    public function test_an_approved_app_gets_tokens_that_work_on_the_mcp_endpoint_and_refresh(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $tokens = $this->connect($user);

        $this->assertNotEmpty($tokens['access_token']);
        $this->assertNotEmpty($tokens['refresh_token']);

        $tools = $this->mcp($tokens['access_token'])->assertOk()->json('result.tools');
        $this->assertContains('genui_capabilities', array_column($tools, 'name'));

        $refreshed = $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $tokens['client_id'],
            'refresh_token' => $tokens['refresh_token'],
        ])->assertOk()->json();
        $this->mcp($refreshed['access_token'])->assertOk();
    }

    public function test_a_client_that_asks_for_no_scope_still_gets_a_usable_token(): void
    {
        $tokens = $this->connect(User::factory()->create(['role' => 'admin']), scope: null);

        $this->mcp($tokens['access_token'])->assertOk();
    }

    public function test_a_token_without_the_mcp_scope_is_refused(): void
    {
        $user = User::factory()->create(['role' => 'admin']);

        Passport::actingAs($user, [], 'api');
        $this->withHeaders(['Accept' => 'application/json, text/event-stream', 'Authorization' => 'Bearer unscoped'])
            ->postJson('/mcp/genui', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertStatus(401);

        Passport::actingAs($user, ['mcp:use'], 'api');
        $this->withHeaders(['Accept' => 'application/json, text/event-stream', 'Authorization' => 'Bearer scoped'])
            ->postJson('/mcp/genui', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertOk();
    }

    public function test_a_valid_token_for_a_role_without_ai_reports_is_forbidden(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $tokens = $this->connect($user);

        app(Settings::class)->set(['allowed_roles' => ['admin']]);
        $this->mcp($tokens['access_token'])->assertStatus(403);
        $this->assertTrue(Activity::where('action', 'mcp.auth_failed')->where('user_id', $user->id)->exists());
    }

    public function test_garbage_bearer_tokens_are_refused(): void
    {
        $this->mcp('eyJ.not.a.jwt')->assertStatus(401);
        $this->mcp('genui_not-a-real-key')->assertStatus(401);
    }

    public function test_personal_genui_keys_keep_working_alongside_oauth(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        [, $plain] = AccessToken::issue($user, 'Claude Code');

        $this->mcp($plain)->assertOk();
    }

    // ── Connections page: connected apps ───────────────────────────────────

    public function test_the_connections_page_lists_the_app_and_disconnecting_it_stops_its_tokens(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $tokens = $this->connect($user);

        $this->actingAs($user)->get('/ai-reports/connections')->assertOk()
            ->assertSee('Connected apps')
            ->assertSee('Claude')
            ->assertSee('Returns to claude.ai');

        $this->actingAs($user)->post("/ai-reports/connections/apps/{$tokens['client_id']}/revoke")
            ->assertRedirect(route('genui.connections.index'))
            ->assertSessionHas('success');

        $this->assertSame(0, Token::where('revoked', false)->count());
        $this->assertSame(0, RefreshToken::where('revoked', false)->count());
        $this->assertTrue(Activity::where('action', 'oauth.revoke')->exists());
        $this->mcp($tokens['access_token'])->assertStatus(401);
        $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token', 'client_id' => $tokens['client_id'], 'refresh_token' => $tokens['refresh_token'],
        ])->assertStatus(400);

        $this->actingAs($user)->get('/ai-reports/connections')->assertOk()->assertSee('No app is connected by sign-in');
    }

    public function test_only_the_owner_or_an_admin_can_disconnect_an_app(): void
    {
        $owner = User::factory()->create(['role' => 'user', 'name' => 'Sara Owner']);
        $tokens = $this->connect($owner);
        $other = User::factory()->create(['role' => 'user']);

        // Another person: their own (empty) list, and naming the owner is refused without a hint.
        $this->actingAs($other)->post("/ai-reports/connections/apps/{$tokens['client_id']}/revoke")->assertNotFound();
        $this->actingAs($other)->post("/ai-reports/connections/apps/{$tokens['client_id']}/revoke", ['user_id' => $owner->id])->assertNotFound();
        $this->assertSame(1, Token::where('revoked', false)->count());

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get('/ai-reports/connections')->assertOk()->assertSee('Sara Owner')->assertSee('Sign-in, returns to claude.ai');
        $this->actingAs($admin)->post("/ai-reports/connections/apps/{$tokens['client_id']}/revoke", ['user_id' => $owner->id])
            ->assertRedirect(route('genui.connections.index'));
        $this->assertSame(0, Token::where('revoked', false)->count());
        $this->assertTrue(Activity::where('action', 'oauth.revoke')->where('user_id', $admin->id)->exists());
    }

    public function test_disconnect_validates_the_person_field(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->from('/ai-reports/connections')
            ->post('/ai-reports/connections/apps/'.Str::uuid().'/revoke', ['user_id' => 'abc'])
            ->assertRedirect('/ai-reports/connections')
            ->assertSessionHasErrors(['user_id' => 'That person could not be identified. Reload the page and try again.']);

        $this->actingAs($admin)->postJson('/ai-reports/connections/apps/'.Str::uuid().'/revoke', ['user_id' => 999999])
            ->assertStatus(422)->assertJsonValidationErrors('user_id');
    }

    public function test_disconnecting_an_app_that_is_not_connected_is_not_found(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post('/ai-reports/connections/apps/'.Str::uuid().'/revoke')->assertNotFound();
    }
}
