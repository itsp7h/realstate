<?php

namespace App\GenUI\Tts;

use App\GenUI\Settings;

class TtsManager
{
    /** @var array<string, TtsProvider>|null */
    private ?array $providers = null;

    public function __construct(private Settings $settings) {}

    /** @return array<string, TtsProvider> */
    public function providers(): array
    {
        if ($this->providers !== null) {
            return $this->providers;
        }
        $cfg = config('genui.tts.providers', []);
        $list = [new PiperProvider($cfg['piper'] ?? [])];
        foreach ($list as $p) {
            // Cloud providers are only registered when an admin allows them.
            if (! $p->isLocal() && ! config('genui.tts.allow_cloud', false)) {
                continue;
            }
            $this->providers[$p->key()] = $p;
        }

        return $this->providers ??= [];
    }

    /** @return list<string> */
    public function availableProviders(): array
    {
        return array_keys(array_filter($this->providers(), fn (TtsProvider $p) => $p->available()));
    }

    public function provider(?string $key = null): ?TtsProvider
    {
        $key ??= (string) $this->settings->get('tts_provider', 'piper');
        $p = $this->providers()[$key] ?? null;

        return $p !== null && $p->available() ? $p : null;
    }

    /** @return list<array> voices across available providers */
    public function voices(?string $language = null): array
    {
        $out = [];
        foreach ($this->providers() as $p) {
            if (! $p->available()) {
                continue;
            }
            foreach ($p->voices() as $v) {
                if ($language === null || $v['language'] === $language) {
                    $out[] = $v + ['provider' => $p->key(), 'local' => $p->isLocal()];
                }
            }
        }

        return $out;
    }
}
