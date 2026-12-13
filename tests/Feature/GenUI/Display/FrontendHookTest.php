<?php

namespace Tests\Feature\GenUI\Display;

use App\GenUI\Settings;
use App\GenUI\Support\Frontend;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class FrontendHookTest extends TestCase
{
    use RefreshDatabase;

    private string $manifestDir;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget('genui.tables_ready');
        // Point public_path() at a temp dir so the test controls the manifest.
        $this->manifestDir = sys_get_temp_dir().'/genui-hook-'.uniqid();
        mkdir($this->manifestDir.'/build', 0777, true);
        $this->app->usePublicPath($this->manifestDir);
    }

    protected function tearDown(): void
    {
        @unlink($this->manifestDir.'/build/manifest.json');
        @rmdir($this->manifestDir.'/build');
        @rmdir($this->manifestDir);
        parent::tearDown();
    }

    private function writeManifest(bool $withEntry): void
    {
        $m = ['resources/js/app.js' => ['file' => 'assets/app.js', 'src' => 'resources/js/app.js', 'isEntry' => true]];
        if ($withEntry) {
            $m[Frontend::ENTRY] = ['file' => 'assets/runtime.js', 'src' => Frontend::ENTRY, 'isEntry' => true, 'css' => ['assets/runtime.css']];
        }
        file_put_contents($this->manifestDir.'/build/manifest.json', json_encode($m));
    }

    public function test_emits_runtime_tags_when_everything_is_ready(): void
    {
        $this->writeManifest(true);
        $html = (string) app(Frontend::class)->tags(User::factory()->create(['role' => 'admin']));

        $this->assertStringContainsString('<meta name="genui-enabled" content="1">', $html);
        $this->assertStringContainsString('assets/runtime.js', $html);
        $this->assertStringContainsString('assets/runtime.css', $html);
    }

    public function test_inert_when_asset_not_built(): void
    {
        $this->writeManifest(false);
        $this->assertSame('', (string) app(Frontend::class)->tags(User::factory()->create(['role' => 'admin'])));

        @unlink($this->manifestDir.'/build/manifest.json');
        $this->assertSame('', (string) app(Frontend::class)->tags(User::factory()->create(['role' => 'admin'])));
    }

    public function test_inert_for_guests_disabled_feature_and_disallowed_roles(): void
    {
        $this->writeManifest(true);
        $hook = app(Frontend::class);

        $this->assertSame('', (string) $hook->tags(null));

        app(Settings::class)->set(['allowed_roles' => ['admin']]);
        $this->assertSame('', (string) app(Frontend::class)->tags(User::factory()->create(['role' => 'maintenance'])));

        config(['genui.enabled' => false]);
        $this->assertSame('', (string) app(Frontend::class)->tags(User::factory()->create(['role' => 'admin'])));
    }

    public function test_admin_pages_still_render_with_the_hook(): void
    {
        $this->writeManifest(true);
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->get('/dashboard')->assertOk()->assertSee('genui-enabled', false);
    }
}
