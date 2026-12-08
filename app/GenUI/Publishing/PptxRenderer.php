<?php

namespace App\GenUI\Publishing;

use App\GenUI\Capabilities;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Turns a frozen deck payload into an editable PowerPoint file
 * (resources/genui-node/render-pptx.mjs, PptxGenJS). The slides are laid out
 * by the same renderer as the browser, from snapshot data only, with no
 * network and no session; text, boxes, lines, tables and common charts become
 * native PowerPoint objects and the rest is placed as pictures.
 */
class PptxRenderer
{
    public function __construct(private Capabilities $capabilities) {}

    /** @return array{bytes:int, ms:int, slides:int, objects:array, diagnostics:array, problems:array} */
    public function render(array $payload, string $outPath): array
    {
        if (! $this->capabilities->available('pptx')) {
            throw new RuntimeException($this->capabilities->formats()['pptx']['reason'] ?? 'PowerPoint export is not available on this server.');
        }
        $caps = $this->capabilities->probe();
        $payload['data'] = PdfRenderer::withColumnTotals((array) $payload['data']);
        [$rw, $rh] = array_map('intval', explode(':', (string) ($payload['definition']['settings']['aspect_ratio'] ?? '16:9')) + [1 => 9]);

        $job = [
            'payload' => $payload,
            'options' => ['layout' => 'slides'],
            'build_dir' => public_path('build'),
            'css_dir' => public_path('css'),
            'entry' => 'resources/js/genui/print.js',
            'chromium' => $caps['chromium'],
            'timeout_ms' => (int) config('genui.node.timeout_seconds', 120) * 1000,
            'pptx' => ['viewport' => [(int) round(720 * $rw / max(1, $rh)), 720]],
        ];

        $jobFile = tempnam(sys_get_temp_dir(), 'genui-pptx-');
        file_put_contents($jobFile, json_encode($job, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        try {
            $process = new Process([(string) config('genui.node.binary', 'node'), base_path('resources/genui-node/render-pptx.mjs'), $jobFile, $outPath], base_path());
            $process->setTimeout((int) config('genui.node.timeout_seconds', 120) + 30);
            $process->run();
            $line = trim((string) collect(explode("\n", trim($process->getOutput())))->last());
            $result = json_decode($line, true);
            if (! is_array($result) || ! ($result['ok'] ?? false)) {
                throw new RuntimeException('PowerPoint export failed: '.($result['error'] ?? trim($process->getErrorOutput()) ?: 'no output'));
            }

            return $result;
        } finally {
            @unlink($jobFile);
        }
    }
}
