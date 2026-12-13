<?php

namespace App\GenUI\Publishing;

use App\GenUI\Capabilities;
use App\GenUI\Data\Column;
use App\GenUI\Data\Decimal;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Turns a frozen render payload into an A4 PDF using headless Chromium
 * (resources/genui-node/render-pdf.mjs). The page is rendered by the same
 * renderer as the live view, from snapshot data only — no network, no
 * session, so a PDF can never show more than the snapshot holds.
 */
class PdfRenderer
{
    public function __construct(private Capabilities $capabilities) {}

    /** @return array{bytes:int, ms:int, diagnostics:array, problems:array} */
    public function render(array $payload, string $outPath, array $options = []): array
    {
        $caps = $this->capabilities->probe();
        if ($caps['chromium'] === null || ! $caps['playwright']) {
            throw new RuntimeException('PDF engine is not installed on this server.');
        }

        $payload['data'] = self::withColumnTotals((array) $payload['data']);
        $print = $payload['definition']['print'] ?? [];
        $meta = $payload['definition']['meta'] ?? [];

        // Decks print as slides (one per page, at PowerPoint's 7.5in height) or as notes pages (A4).
        $kind = $payload['document']['kind'] ?? ($payload['definition']['kind'] ?? 'report');
        $layout = $kind === 'deck' ? ($options['layout'] ?? 'slides') : 'report';
        $options['layout'] = $layout;
        $slidePage = null;
        if ($layout === 'slides') {
            [$rw, $rh] = array_map('intval', explode(':', (string) ($payload['definition']['settings']['aspect_ratio'] ?? '16:9')) + [1 => 9]);
            $slidePage = ['width' => round(7.5 * $rw / max(1, $rh), 3).'in', 'height' => '7.5in', 'viewport' => [(int) round(720 * $rw / max(1, $rh)), 720]];
        }

        $job = [
            'payload' => $payload,
            'options' => $options,
            'build_dir' => public_path('build'),
            'css_dir' => public_path('css'),
            'entry' => 'resources/js/genui/print.js',
            'chromium' => $caps['chromium'],
            'timeout_ms' => (int) config('genui.node.timeout_seconds', 120) * 1000,
            'pdf' => [
                'landscape' => ($options['orientation'] ?? $print['orientation'] ?? 'portrait') === 'landscape',
                'margins' => $print['margins'] ?? 'normal',
                'header' => $print['header'] ?? ($meta['title'] ?? ''),
                'footer' => $print['footer'] ?? ($payload['branding']['organization'] ?? ''),
                'page_numbers' => $print['page_numbers'] ?? true,
                'confidentiality' => in_array($meta['confidentiality'] ?? null, ['confidential', 'restricted'], true) ? ucfirst($meta['confidentiality']) : '',
                'page' => $slidePage,
            ],
        ];

        $jobFile = tempnam(sys_get_temp_dir(), 'genui-pdf-');
        file_put_contents($jobFile, json_encode($job, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        try {
            $process = new Process([(string) config('genui.node.binary', 'node'), base_path('resources/genui-node/render-pdf.mjs'), $jobFile, $outPath], base_path());
            $process->setTimeout((int) config('genui.node.timeout_seconds', 120) + 15);
            $process->run();
            $line = trim((string) collect(explode("\n", trim($process->getOutput())))->last());
            $result = json_decode($line, true);
            if (! is_array($result) || ! ($result['ok'] ?? false)) {
                throw new RuntimeException('PDF rendering failed: '.($result['error'] ?? trim($process->getErrorOutput()) ?: 'no output'));
            }

            return $result;
        } finally {
            @unlink($jobFile);
        }
    }

    /** Exact (bcmath) totals for every numeric column, for printed table footers. */
    public static function withColumnTotals(array $data): array
    {
        foreach ($data as $id => $frame) {
            if (! is_array($frame) || empty($frame['columns'])) {
                continue;
            }
            $totals = [];
            foreach ($frame['columns'] as $c) {
                $col = Column::fromArray($c);
                if ($col->isNumeric()) {
                    $sum = Decimal::sum(array_column($frame['rows'] ?? [], $col->key));
                    $totals[$col->key] = $col->type === 'integer' ? (int) $sum : Decimal::of($sum, $col->scale());
                }
            }
            $data[$id]['meta'] = ($frame['meta'] ?? []) + ['column_totals' => $totals];
        }

        return $data;
    }
}
