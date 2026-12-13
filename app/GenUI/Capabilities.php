<?php

namespace App\GenUI;

use App\GenUI\Tts\TtsManager;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * What this installation can actually do, probed from the environment (§62:
 * "do not advertise unsupported or unfinished export formats"). Results are
 * cached briefly; a missing tool simply removes the formats that need it.
 */
class Capabilities
{
    public function __construct(private Settings $settings) {}

    public function probe(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget('genui.capabilities');
        }

        return Cache::remember('genui.capabilities', 300, function () {
            $node = $this->nodeVersion();
            $nodeModules = base_path('node_modules');

            return [
                'node' => $node,
                'chromium' => $this->chromium(),
                'playwright' => $node !== null && is_dir("{$nodeModules}/playwright-core"),
                'pptxgenjs' => $node !== null && is_dir("{$nodeModules}/pptxgenjs"),
                'ffmpeg' => $this->binary((string) config('genui.audio.ffmpeg', 'ffmpeg'), '-version'),
                'ffprobe' => $this->binary((string) config('genui.audio.ffprobe', 'ffprobe'), '-version'),
                'tts' => app(TtsManager::class)->availableProviders(),
            ];
        });
    }

    /** @return array<string, array{available: bool, reason?: string, kind: list<string>}> */
    public function formats(): array
    {
        $p = $this->probe();
        $pdf = $p['chromium'] !== null && $p['playwright'];
        // PPTX lays slides out in the same headless browser as PDF, then rebuilds them with PptxGenJS.
        $pptx = $p['pptxgenjs'] && $pdf;
        $audio = $p['ffmpeg'] !== null && $p['tts'] !== [] && $this->settings->get('narration_enabled', true);
        $why = fn (bool $ok, string $reason) => $ok ? [] : ['reason' => $reason];

        return [
            'print_preview' => ['available' => $pdf, 'kind' => ['report', 'deck']] + $why($pdf, 'PDF engine (headless Chromium) is not installed'),
            'pdf' => ['available' => $pdf, 'kind' => ['report', 'deck']] + $why($pdf, 'PDF engine (headless Chromium) is not installed'),
            'data_csv' => ['available' => true, 'kind' => ['report', 'deck']],
            'pptx' => ['available' => $pptx, 'kind' => ['deck']] + $why($pptx, $pdf ? 'PptxGenJS is not installed (npm)' : 'PDF engine (headless Chromium) is not installed'),
            'narrated_pptx' => ['available' => $pptx && $audio, 'kind' => ['deck']] + $why($pptx && $audio, 'needs PPTX + narration audio'),
            'speaker_notes_txt' => ['available' => true, 'kind' => ['deck']],
            'speaker_notes_md' => ['available' => true, 'kind' => ['deck']],
            'speaker_notes_docx' => ['available' => true, 'kind' => ['deck']],
            'speaker_notes_pdf' => ['available' => $pdf, 'kind' => ['deck']] + $why($pdf, 'PDF engine is not installed'),
            'narration_script' => ['available' => true, 'kind' => ['deck']],
            'audio_mp3' => ['available' => $audio, 'kind' => ['deck']] + $why($audio, 'TTS engine and/or FFmpeg are not installed'),
            'audio_wav' => ['available' => $audio, 'kind' => ['deck']] + $why($audio, 'TTS engine and/or FFmpeg are not installed'),
            'subtitles_srt' => ['available' => true, 'kind' => ['deck']],
            'subtitles_vtt' => ['available' => true, 'kind' => ['deck']],
            'transcript' => ['available' => true, 'kind' => ['deck']],
            'package_zip' => ['available' => true, 'kind' => ['deck', 'report']],
            'video_mp4' => ['available' => false, 'kind' => ['deck'], 'reason' => 'Video export is not enabled on this installation'],
        ];
    }

    public function available(string $format): bool
    {
        return (bool) ($this->formats()[$format]['available'] ?? false);
    }

    private function nodeVersion(): ?string
    {
        $out = $this->run([(string) config('genui.node.binary', 'node'), '--version']);

        return $out !== null && preg_match('/^v(\d+)\./', $out, $m) && (int) $m[1] >= 18 ? trim($out) : null;
    }

    private function chromium(): ?string
    {
        $path = config('genui.node.chromium');

        return is_string($path) && $path !== '' && is_file($path) && is_executable($path) ? $path : null;
    }

    private function binary(string $bin, string $arg): ?string
    {
        $path = str_contains($bin, '/') ? $bin : (new ExecutableFinder)->find($bin);
        if ($path === null || ! is_executable($path)) {
            return null;
        }

        return $this->run([$path, $arg]) !== null ? $path : null;
    }

    private function run(array $cmd): ?string
    {
        try {
            $p = new Process($cmd);
            $p->setTimeout(5);
            $p->run();

            return $p->isSuccessful() ? trim($p->getOutput()) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
