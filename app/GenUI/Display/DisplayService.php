<?php

namespace App\GenUI\Display;

use App\GenUI\Documents\DocumentService;
use App\GenUI\Support\Audit;
use App\GenUI\Support\LiveEpochs;
use App\Models\GenUI\Display;
use App\Models\GenUI\DisplayEvent;
use App\Models\GenUI\Document;
use App\Models\User;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Display sessions and the delivery lifecycle of presentation events (§9).
 *
 *   accepted ──poll──▶ delivered ──ack──▶ acknowledged ──ack──▶ rendered | failed
 *        └────────── expired (no poll within retention) ──────────┘
 *
 * The transport here is polling (no WebSocket server exists on this
 * infrastructure); callers never depend on that — they dispatch and read
 * states. MCP tools report these states verbatim, so "the report is on your
 * screen" is only ever said after the browser confirmed it rendered.
 */
class DisplayService
{
    public const EVENT_TYPES = [
        'present', 'update', 'close', 'highlight', 'focus', 'filters', 'resize', 'view', 'theme',
        'compare', 'slideshow', 'refresh',
    ];

    public function __construct(private Audit $audit, private LiveEpochs $epochs) {}

    /** @return array{0: Display, 1: string} the display and its plain per-tab secret */
    public function register(User $user, array $attrs): array
    {
        $secret = Str::random(40);
        $device = in_array($attrs['device'] ?? null, ['desktop', 'tablet', 'mobile', 'tv'], true) ? $attrs['device'] : 'desktop';

        $display = DB::transaction(function () use ($user, $attrs, $secret, $device) {
            $name = trim((string) ($attrs['name'] ?? '')) ?: $this->defaultName($user, $device, (string) ($attrs['client'] ?? ''));
            $hasDefault = Display::where('user_id', $user->id)->where('is_default', true)->online()->exists();

            return Display::create([
                'user_id' => $user->id,
                'secret_hash' => hash('sha256', $secret),
                'name' => mb_substr($name, 0, 60),
                'device' => $device,
                'client' => isset($attrs['client']) ? mb_substr((string) $attrs['client'], 0, 120) : null,
                'viewport_w' => $attrs['viewport_w'] ?? null,
                'viewport_h' => $attrs['viewport_h'] ?? null,
                'capabilities' => $attrs['capabilities'] ?? [],
                'is_default' => ! $hasDefault && ($attrs['make_default'] ?? true),
                'last_seen_at' => now(),
                'expires_at' => now()->addHours((int) config('genui.display.session_ttl_hours', 12)),
            ]);
        });

        $this->audit->log('display.register', $user->id, ['name' => $display->name, 'device' => $device], displayId: $display->id);

        return [$display, $secret];
    }

    private function defaultName(User $user, string $device, string $client): string
    {
        $base = match ($device) {
            'mobile' => 'Phone',
            'tablet' => 'Tablet',
            'tv' => 'Large display',
            default => 'Desktop',
        };
        if (preg_match('/(Edg|Firefox|Chrome|Safari)/', $client, $m)) {
            $base .= ' · '.str_replace('Edg', 'Edge', $m[1]);
        }
        $n = Display::where('user_id', $user->id)->online()->where('name', 'like', $base.'%')->count();

        return $n > 0 ? "{$base} ".($n + 1) : $base;
    }

    public function verify(Display $display, User $user, ?string $secret): bool
    {
        return $display->user_id === $user->id
            && is_string($secret) && hash_equals($display->secret_hash, hash('sha256', $secret))
            && ($display->expires_at === null || $display->expires_at->isFuture());
    }

    /**
     * Heartbeat + fetch pending events. Marks returned events delivered.
     *
     * @return array{events: list<array>, epochs: array<string,int>, interval_ms: int}
     */
    public function poll(Display $display, int $after, array $state = []): array
    {
        $updates = ['last_seen_at' => now()];
        foreach (['viewport_w', 'viewport_h'] as $k) {
            if (isset($state[$k])) {
                $updates[$k] = (int) $state[$k];
            }
        }
        if (array_key_exists('context', $state) && is_array($state['context'])) {
            $updates['context'] = $state['context'];
        }
        $display->update($updates);

        $events = $display->events()
            ->where('seq', '>', $after)
            ->whereIn('status', ['accepted', 'delivered'])
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->orderBy('seq')->limit(20)->get();

        if ($events->isNotEmpty()) {
            DisplayEvent::whereIn('id', $events->where('status', 'accepted')->pluck('id'))
                ->update(['status' => 'delivered', 'delivered_at' => now()]);
        }

        return [
            'events' => $events->map(fn (DisplayEvent $e) => [
                'seq' => $e->seq,
                'type' => $e->type,
                'document_id' => $e->document_id,
                'version' => $e->version,
                'payload' => $e->payload ?? (object) [],
            ])->values()->all(),
            'epochs' => $this->epochs->current(),
            'interval_ms' => (int) config('genui.display.poll_interval_ms', 1500),
        ];
    }

    public function ack(Display $display, int $seq, string $state, array $diagnostics = []): ?DisplayEvent
    {
        $event = $display->events()->where('seq', $seq)->first();
        if ($event === null) {
            return null;
        }
        $order = ['accepted' => 0, 'delivered' => 1, 'acknowledged' => 2, 'rendered' => 3, 'failed' => 3, 'expired' => 3];
        $next = match ($state) {
            'received' => 'acknowledged',
            'rendered' => 'rendered',
            'failed' => 'failed',
            default => null,
        };
        if ($next === null || $order[$next] <= ($order[$event->status] ?? 0)) {
            return $event; // ignore duplicates and out-of-order acks
        }
        $event->update([
            'status' => $next,
            'acknowledged_at' => $event->acknowledged_at ?? now(),
            'completed_at' => in_array($next, ['rendered', 'failed'], true) ? now() : null,
            'diagnostics' => $diagnostics === [] ? $event->diagnostics : array_slice($diagnostics, 0, 30),
        ]);
        if ($next === 'failed') {
            $this->audit->log('display.render_failed', $display->user_id, ['seq' => $seq, 'type' => $event->type, 'diagnostics' => $diagnostics],
                outcome: 'error', documentId: $event->document_id, displayId: $display->id);
        }

        return $event;
    }

    /**
     * Resolve a target the AI named to one of the user's displays.
     * "default"/null → the default display if online, else the most recently
     * active one. Shared management displays are only reachable by explicit
     * name or id, and only for non-confidential documents.
     */
    public function resolveTarget(User $user, ?string $target, ?Document $doc = null): ?Display
    {
        $own = Display::where('user_id', $user->id)->online();
        if ($target === null || $target === '' || in_array(strtolower($target), ['default', 'active', 'active_display', 'current'], true)) {
            return (clone $own)->where('is_default', true)->latest('last_seen_at')->first()
                ?? (clone $own)->latest('last_seen_at')->first();
        }

        $match = (clone $own)->where(fn ($q) => $q->where('id', $target)->orWhereRaw('lower(name) = ?', [mb_strtolower($target)]))->latest('last_seen_at')->first();
        if ($match !== null) {
            return $match;
        }

        $shared = Display::where('is_shared', true)->online()
            ->where(fn ($q) => $q->where('id', $target)->orWhereRaw('lower(name) = ?', [mb_strtolower($target)]))->first();
        if ($shared !== null && $doc !== null && $this->sharedAllowed($doc)) {
            return $shared;
        }

        return null;
    }

    private function sharedAllowed(Document $doc): bool
    {
        $level = app(DocumentService::class)->definition($doc)['meta']['confidentiality'] ?? 'internal';

        return in_array($level, ['public', 'internal'], true);
    }

    /** @return list<Display> */
    public function online(User $user): array
    {
        return Display::where('user_id', $user->id)->online()->orderByDesc('is_default')->latest('last_seen_at')->get()->all();
    }

    public function dispatch(Display $display, string $type, array $payload = [], ?Document $doc = null, ?int $version = null, ?string $idempotencyKey = null): DisplayEvent
    {
        if ($idempotencyKey !== null) {
            $existing = $display->events()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($display, $type, $payload, $doc, $version, $idempotencyKey) {
            $locked = Display::query()->lockForUpdate()->findOrFail($display->id);
            $seq = $locked->last_seq + 1;
            $locked->update(['last_seq' => $seq]);

            return DisplayEvent::create([
                'display_id' => $display->id,
                'seq' => $seq,
                'type' => $type,
                'document_id' => $doc?->id,
                'version' => $version,
                'payload' => $payload,
                'status' => 'accepted',
                'idempotency_key' => $idempotencyKey,
                'expires_at' => now()->addMinutes((int) config('genui.display.retain_undelivered_minutes', 10)),
            ]);
        });
    }

    /**
     * Wait briefly for the browser to confirm, so the AI hears the truth.
     * Returns the event in whatever state it reached.
     */
    public function awaitOutcome(DisplayEvent $event, ?float $seconds = null): DisplayEvent
    {
        // Callers may ask for a shorter wait for quick commands, never a longer one than configured.
        $configured = (float) config('genui.display.ack_wait_seconds', 6);
        $seconds = $seconds === null ? $configured : min($seconds, $configured);

        // Waiting holds a PHP worker, so only a few calls may wait at once, server-wide.
        // Slots are expiring locks: a worker that dies frees its slot on its own.
        $slot = $this->waitSlot((int) ceil($seconds) + 2);
        if ($slot === null) {
            return $event->refresh();
        }
        try {
            $deadline = microtime(true) + $seconds;
            while (microtime(true) < $deadline) {
                $event->refresh();
                if (in_array($event->status, ['rendered', 'failed', 'expired'], true)) {
                    return $event;
                }
                usleep(250_000);
            }

            return $event->refresh();
        } finally {
            $slot->release();
        }
    }

    private function waitSlot(int $ttl): ?Lock
    {
        for ($i = 0; $i < max(0, (int) config('genui.display.max_concurrent_waits', 2)); $i++) {
            $lock = Cache::lock("genui:wait-slot:{$i}", $ttl);
            if ($lock->get()) {
                return $lock;
            }
        }

        return null;
    }

    /** Displays currently showing a document (per their reported context). @return list<Display> */
    public function showing(User $user, Document $doc): array
    {
        return array_values(array_filter($this->online($user), function (Display $d) use ($doc) {
            foreach ($d->context['presentations'] ?? [] as $p) {
                if (($p['document_id'] ?? null) === $doc->id) {
                    return true;
                }
            }

            return false;
        }));
    }

    public function close(Display $display): void
    {
        $display->update(['expires_at' => now(), 'is_default' => false]);
    }

    public function makeDefault(Display $display): void
    {
        DB::transaction(function () use ($display) {
            Display::where('user_id', $display->user_id)->where('id', '!=', $display->id)->update(['is_default' => false]);
            $display->update(['is_default' => true]);
        });
    }

    /** Housekeeping: expire undelivered events, drop dead displays. */
    public function prune(): array
    {
        $expired = DisplayEvent::whereIn('status', ['accepted', 'delivered'])->where('expires_at', '<', now())
            ->update(['status' => 'expired', 'completed_at' => now()]);
        $dead = Display::where(fn ($q) => $q->where('expires_at', '<', now()->subDay())
            ->orWhere('last_seen_at', '<', now()->subDays(2)))->delete();

        return ['expired_events' => $expired, 'deleted_displays' => $dead];
    }

    /** Plain-language delivery state for tool results (§8). */
    public static function describe(?DisplayEvent $event): array
    {
        if ($event === null) {
            return ['delivery' => 'no_display', 'message' => 'No connected display: open the application in a browser to receive presentations.'];
        }
        $messages = [
            'accepted' => 'Accepted, but the display has not picked it up yet (it may be asleep or its tab hidden).',
            'delivered' => 'Delivered to the display; waiting for the browser to confirm.',
            'acknowledged' => 'The browser received it and is rendering.',
            'rendered' => 'Rendered on screen.',
            'failed' => 'The browser reported a rendering failure.',
            'expired' => 'Expired before any display picked it up.',
        ];

        return array_filter([
            'delivery' => $event->status,
            'event_seq' => $event->seq,
            'message' => $messages[$event->status] ?? $event->status,
            'diagnostics' => $event->diagnostics,
        ], fn ($v) => $v !== null);
    }
}
