<?php

namespace App\GenUI;

use App\Models\GenUI\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Admin-editable GenUI settings layered over config/genui.php. A setting
 * missing from the table falls back to config, so GenUI works before an
 * admin has ever opened the settings page.
 */
class Settings
{
    public const KEYS = [
        'enabled' => 'bool',
        'mcp_enabled' => 'bool',
        'presentations_enabled' => 'bool',
        'narration_enabled' => 'bool',
        'video_enabled' => 'bool',
        'playground' => 'bool',
        'allowed_roles' => 'list',
        'disabled_component_categories' => 'list',
        'default_theme' => 'string',
        'default_orientation' => 'string',
        'pdf_color_mode' => 'string',
        'export_retention_days' => 'int',
        'retain_undelivered_minutes' => 'int',
        'max_components' => 'int',
        'max_slides' => 'int',
        'max_narration_seconds' => 'int',
        'concurrent_jobs_per_user' => 'int',
        'audit_enabled' => 'bool',
        'tts_provider' => 'string',
        'narration_languages' => 'list',
    ];

    private ?array $cache = null;

    public function defaults(): array
    {
        return [
            'enabled' => (bool) config('genui.enabled', true),
            'mcp_enabled' => true,
            'presentations_enabled' => true,
            'narration_enabled' => true,
            'video_enabled' => false,
            'playground' => (bool) config('genui.playground'),
            'allowed_roles' => config('genui.roles'),
            'disabled_component_categories' => [],
            'default_theme' => 'adaptive',
            'default_orientation' => 'auto',
            'pdf_color_mode' => 'full',
            'export_retention_days' => (int) config('genui.storage.export_retention_days', 30),
            'retain_undelivered_minutes' => (int) config('genui.display.retain_undelivered_minutes', 10),
            'max_components' => (int) config('genui.limits.max_components', 80),
            'max_slides' => (int) config('genui.limits.max_slides', 60),
            'max_narration_seconds' => (int) config('genui.limits.max_narration_seconds', 3600),
            'concurrent_jobs_per_user' => (int) config('genui.limits.concurrent_jobs_per_user', 3),
            'audit_enabled' => true,
            'tts_provider' => (string) config('genui.tts.default', 'piper'),
            'narration_languages' => ['en', 'ar'],
        ];
    }

    public function all(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }
        $stored = [];
        try {
            if (Schema::hasTable('genui_settings')) {
                $stored = Cache::remember('genui.settings', 60, fn () => Setting::query()->pluck('value', 'key')->all());
            }
        } catch (\Throwable) {
            $stored = [];
        }

        return $this->cache = array_merge($this->defaults(), array_intersect_key($stored, self::KEYS));
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    public function set(array $values, ?int $userId = null): void
    {
        foreach ($values as $key => $value) {
            if (! isset(self::KEYS[$key])) {
                continue;
            }
            Setting::updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $userId]);
        }
        Cache::forget('genui.settings');
        $this->cache = null;
        $this->applyLimits();
    }

    /** Push admin limits into runtime config so validators read one place. */
    public function applyLimits(): void
    {
        $all = $this->all();
        config([
            'genui.limits.max_components' => $all['max_components'],
            'genui.limits.max_slides' => $all['max_slides'],
            'genui.limits.max_narration_seconds' => $all['max_narration_seconds'],
            'genui.limits.concurrent_jobs_per_user' => $all['concurrent_jobs_per_user'],
            'genui.storage.export_retention_days' => $all['export_retention_days'],
        ]);
    }

    public function userMayUse(?\App\Models\User $user): bool
    {
        return $user !== null && $this->get('enabled') && in_array($user->role, (array) $this->get('allowed_roles'), true);
    }
}
