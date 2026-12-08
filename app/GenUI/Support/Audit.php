<?php

namespace App\GenUI\Support;

use App\GenUI\Settings;
use App\Models\GenUI\Activity;
use Illuminate\Support\Facades\Log;

/** Records presentation activity, denials and failures (§6 M, §23). */
class Audit
{
    public function __construct(private Settings $settings) {}

    public function log(string $action, ?int $userId, array $details = [], string $channel = 'web', string $outcome = 'ok',
        ?string $documentId = null, ?string $displayId = null, ?int $durationMs = null): void
    {
        if (! $this->settings->get('audit_enabled', true) && $outcome === 'ok') {
            return;
        }
        try {
            Activity::create([
                'user_id' => $userId,
                'document_id' => $documentId,
                'display_id' => $displayId,
                'channel' => $channel,
                'action' => substr($action, 0, 40),
                'outcome' => $outcome,
                'details' => self::scrub($details),
                'duration_ms' => $durationMs,
                'ip' => request()?->ip(),
            ]);
        } catch (\Throwable $e) {
            // Auditing must never break the action being audited.
            Log::warning('GenUI audit write failed', ['action' => $action, 'error' => $e->getMessage()]);
        }
    }

    /** Keep audit rows small and free of business data payloads. */
    private static function scrub(array $details): array
    {
        array_walk_recursive($details, function (&$v) {
            if (is_string($v) && mb_strlen($v) > 300) {
                $v = mb_substr($v, 0, 300).'…';
            }
        });
        unset($details['definition'], $details['rows'], $details['data']);

        return $details;
    }
}
