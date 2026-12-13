<?php

/*
|--------------------------------------------------------------------------
| TAKEONE GenUI
|--------------------------------------------------------------------------
| Defaults for the generative reporting & presentation engine. Admin-editable
| values (feature flags, retention, limits) are overridden at runtime from the
| genui_settings table — see App\GenUI\Settings. Everything here is safe to
| ship: no secrets.
*/

return [

    'enabled' => env('GENUI_ENABLED', true),

    // Roles allowed to use GenUI at all (displays, library, studio). MCP access
    // additionally needs a personal GenUI token.
    'roles' => ['admin', 'user', 'accountant', 'maintenance'],

    // Developer playground: never in production unless explicitly enabled.
    'playground' => env('GENUI_PLAYGROUND', env('APP_ENV') !== 'production'),

    'limits' => [
        'max_definition_bytes' => 262144,      // 256 KB
        'max_components' => 80,
        'max_depth' => 6,
        'max_bindings' => 24,
        'max_inline_rows' => 500,
        'max_dataset_rows' => 5000,
        'max_render_rows' => 2000,              // rows shipped to a browser per binding
        'max_slides' => 60,
        'max_elements_per_slide' => 30,
        'max_versions_kept' => 0,    // 0 = keep every version
        'max_narration_seconds' => 3600,
        'max_export_bytes' => 268435456,        // 256 MB package cap
        'concurrent_jobs_per_user' => 3,
        // Chromium exports (PDF, PPTX, package) running at once on the whole server. Each one
        // holds a PHP worker for its full run when there is no queue worker (pm.max_children is 5).
        'concurrent_render_jobs' => 2,
        'max_documents_per_user' => 1000,
        'mcp_requests_per_minute' => 120,
    ],

    'display' => [
        'transport' => 'poll',
        'poll_interval_ms' => 1500,
        'poll_interval_hidden_ms' => 10000,
        'heartbeat_ttl_seconds' => 45,          // offline after this without a poll
        'session_ttl_hours' => 12,
        'ack_wait_seconds' => 6,
        // Assistant calls waiting for a browser to confirm, server-wide. Beyond this they
        // return at once ("sent") instead of holding another PHP worker.
        'max_concurrent_waits' => 2,
        'retain_undelivered_minutes' => 10,
    ],

    'jobs' => [
        // after_response: run in the PHP-FPM worker after the response is sent
        //   (works without a queue worker — the current server setup).
        // queue: dispatch to the default queue (needs `php artisan queue:work`).
        // sync: run inline (tests, CLI).
        'driver' => env('GENUI_JOBS', 'after_response'),
        'timeout_seconds' => 300,
    ],

    'storage' => [
        'disk' => 'local',
        'root' => 'genui',
        'export_retention_days' => 30,
        'activity_retention_days' => 180,
    ],

    'node' => [
        'binary' => env('GENUI_NODE', 'node'),
        'chromium' => env('GENUI_CHROMIUM'),     // absolute path; PDF export is unavailable without it
        'timeout_seconds' => 120,
    ],

    'audio' => [
        'ffmpeg' => env('GENUI_FFMPEG', 'ffmpeg'),
        'ffprobe' => env('GENUI_FFPROBE', 'ffprobe'),
    ],

    'tts' => [
        'default' => env('GENUI_TTS', 'piper'),
        'providers' => [
            'piper' => [
                'binary' => env('GENUI_PIPER', '/opt/genui/piper/piper'),
                'voices_path' => env('GENUI_PIPER_VOICES', '/opt/genui/piper/voices'),
            ],
        ],
        // Narration text never leaves the server unless a cloud provider is
        // added here AND enabled by an admin (§56).
        'allow_cloud' => false,
    ],

    'mcp' => [
        'token_prefix' => 'genui_',
        'token_ttl_days' => 90,
    ],
];
