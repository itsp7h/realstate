<?php

namespace App\GenUI\Tts;

/**
 * Text-to-speech provider contract (§56). Providers are pluggable; the
 * narration engine never depends on a specific vendor, and the rest of GenUI
 * works when no provider is installed at all.
 */
interface TtsProvider
{
    public function key(): string;

    public function label(): string;

    /** Runs on this server (narration text never leaves it). */
    public function isLocal(): bool;

    public function available(): bool;

    /**
     * @return list<array{id: string, language: string, name: string, gender?: string, quality?: string, dialect?: string, tested?: bool}>
     */
    public function voices(): array;

    /**
     * Synthesize $text to a WAV file at $outPath.
     *
     * @param  array{rate?: float, pause_ms?: int, pitch?: float}  $options
     * @return array{path: string, sample_rate?: int}
     */
    public function synthesize(string $text, string $voiceId, string $outPath, array $options = []): array;
}
