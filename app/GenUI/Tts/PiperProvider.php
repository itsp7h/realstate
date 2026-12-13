<?php

namespace App\GenUI\Tts;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Piper (MIT, rhasspy) — fast, fully local neural TTS with ONNX voices.
 * Voices are discovered from *.onnx files (+ .onnx.json) in the voices dir;
 * nothing is downloaded at runtime.
 */
class PiperProvider implements TtsProvider
{
    public function __construct(private array $config = []) {}

    public function key(): string
    {
        return 'piper';
    }

    public function label(): string
    {
        return 'Piper (local neural TTS)';
    }

    public function isLocal(): bool
    {
        return true;
    }

    private function binary(): string
    {
        return (string) ($this->config['binary'] ?? '/opt/genui/piper/piper');
    }

    private function voicesPath(): string
    {
        return rtrim((string) ($this->config['voices_path'] ?? '/opt/genui/piper/voices'), '/');
    }

    public function available(): bool
    {
        return is_file($this->binary()) && is_executable($this->binary()) && $this->voices() !== [];
    }

    public function voices(): array
    {
        $out = [];
        foreach (glob($this->voicesPath().'/*.onnx') ?: [] as $model) {
            $meta = is_file($model.'.json') ? json_decode((string) file_get_contents($model.'.json'), true) : null;
            $id = basename($model, '.onnx');
            // Piper ids look like "en_GB-alba-medium" / "ar_JO-kareem-medium".
            [$locale, $name, $quality] = array_pad(explode('-', $id, 3), 3, null);
            $lang = strtolower(substr((string) ($meta['language']['family'] ?? $locale), 0, 2));
            $out[] = array_filter([
                'id' => $id,
                'language' => $lang,
                'locale' => $meta['language']['code'] ?? $locale,
                'name' => ucfirst((string) $name),
                'quality' => $quality,
                'dialect' => $meta['language']['name_english'] ?? null,
                'region' => $meta['language']['country_english'] ?? null,
                'sample_rate' => $meta['audio']['sample_rate'] ?? null,
            ], fn ($v) => $v !== null);
        }

        return $out;
    }

    public function synthesize(string $text, string $voiceId, string $outPath, array $options = []): array
    {
        if (! preg_match('/^[A-Za-z0-9_\-]+$/', $voiceId)) {
            throw new RuntimeException('Invalid voice id.');
        }
        $model = $this->voicesPath()."/{$voiceId}.onnx";
        if (! is_file($model)) {
            throw new RuntimeException("Voice {$voiceId} is not installed.");
        }
        $rate = (float) ($options['rate'] ?? 1.0);
        $cmd = [$this->binary(), '--model', $model, '--output_file', $outPath,
            '--length_scale', (string) round(1 / max(0.5, min(2.0, $rate)), 3),
            '--sentence_silence', (string) round(((int) ($options['pause_ms'] ?? 250)) / 1000, 3)];

        $p = new Process($cmd);
        $p->setInput($text);
        $p->setTimeout(300);
        $p->run();
        if (! $p->isSuccessful() || ! is_file($outPath) || filesize($outPath) < 100) {
            throw new RuntimeException('Piper failed: '.mb_substr(trim($p->getErrorOutput()), 0, 300));
        }

        return ['path' => $outPath];
    }
}
