<?php

namespace App\GenUI\Publishing;

use ZipArchive;

/**
 * The data behind a report, as CSV: one file per binding (zipped when there
 * is more than one). Values are the exact stored strings — no formatting —
 * so spreadsheets get the real figures. Cells that a spreadsheet would treat
 * as formulas are neutralised (CSV injection).
 */
class CsvExporter
{
    /** @return array{path:string, filename:string, mime:string} */
    public function export(array $data, string $dir, string $base): array
    {
        $frames = array_filter($data, fn ($f) => is_array($f) && ! isset($f['meta']['error']));
        if (count($frames) === 1) {
            $id = array_key_first($frames);
            $path = "{$dir}/{$base}.csv";
            $this->write($frames[$id], $path);

            return ['path' => $path, 'filename' => "{$base}.csv", 'mime' => 'text/csv'];
        }

        $zipPath = "{$dir}/{$base}-data.zip";
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($frames as $id => $frame) {
            $tmp = tempnam(sys_get_temp_dir(), 'genui-csv-');
            $this->write($frame, $tmp);
            $zip->addFromString(preg_replace('/[^A-Za-z0-9_\-]/', '_', (string) $id).'.csv', (string) file_get_contents($tmp));
            @unlink($tmp);
        }
        $zip->close();

        return ['path' => $zipPath, 'filename' => "{$base}-data.zip", 'mime' => 'application/zip'];
    }

    public function write(array $frame, string $path): void
    {
        $fh = fopen($path, 'w');
        fwrite($fh, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel reads Arabic names correctly
        $keys = array_column($frame['columns'], 'key');
        fputcsv($fh, array_map(fn ($c) => self::safe($c['label'] ?? $c['key']), $frame['columns']), ',', '"', '');
        foreach ($frame['rows'] ?? [] as $row) {
            fputcsv($fh, array_map(fn ($k) => self::safe($row[$k] ?? ''), $keys), ',', '"', '');
        }
        fclose($fh);
    }

    public static function safe(mixed $v): string
    {
        if (is_bool($v)) {
            return $v ? 'true' : 'false';
        }
        $s = (string) $v;
        // Numbers (including negatives) stay as numbers; text starting with a formula trigger is quoted.
        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($s)) {
            return "'".$s;
        }

        return $s;
    }
}
