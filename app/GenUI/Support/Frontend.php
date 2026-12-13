<?php

namespace App\GenUI\Support;

use App\GenUI\Settings;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\HtmlString;

/**
 * Decides whether the admin layout loads the GenUI display runtime, and
 * emits its tags. Inert (empty output) until the feature is enabled, the
 * user's role may use it, the tables are migrated and the built asset
 * exists — so shipping the layout hook can never break a page.
 */
class Frontend
{
    public const ENTRY = 'resources/js/genui/runtime.js';

    public function __construct(private Settings $settings) {}

    public function enabledFor(?User $user): bool
    {
        return $user !== null
            && config('genui.enabled')
            && $this->settings->userMayUse($user)
            && $this->tablesReady()
            && $this->assetBuilt();
    }

    public function tags(?User $user): HtmlString
    {
        if (! $this->enabledFor($user)) {
            return new HtmlString('');
        }

        return new HtmlString('<meta name="genui-enabled" content="1">'."\n    ".Vite::withEntryPoints([self::ENTRY])->toHtml());
    }

    /**
     * Whether the "AI reports" pages can be shown to this user: the tables
     * exist and they may use GenUI, or they are an admin (who must be able
     * to reach the settings that switch it on).
     */
    public function navVisible(?User $user): bool
    {
        return $user !== null && $this->tablesReady() && ($this->settings->userMayUse($user) || $user->isAdmin());
    }

    public function tablesReady(): bool
    {
        return Cache::remember('genui.tables_ready', 600, function () {
            try {
                return Schema::hasTable('genui_displays') && Schema::hasTable('genui_display_events');
            } catch (\Throwable) {
                return false;
            }
        });
    }

    /** Tags for another GenUI entry (e.g. the playground), or nothing when it is not built. */
    public function entryTags(string $entry): HtmlString
    {
        return new HtmlString($this->assetBuilt($entry) ? Vite::withEntryPoints([$entry])->toHtml() : '');
    }

    public function assetBuilt(string $entry = self::ENTRY): bool
    {
        if (Vite::isRunningHot()) {
            return true;
        }
        $manifest = public_path('build/manifest.json');
        if (! is_file($manifest)) {
            return false;
        }
        $json = json_decode((string) file_get_contents($manifest), true);

        return is_array($json) && isset($json[$entry]);
    }
}
