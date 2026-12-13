<?php

namespace App\GenUI\Publishing;

use ZipArchive;

/**
 * Text deliverables of a deck (§53, §54, §60): speaker notes (TXT, Markdown,
 * DOCX), the narration script, subtitles (SRT, WebVTT) and a transcript.
 *
 * Every document names each slide by number and title. Subtitle timing is
 * estimated from script length until narration audio exists, and the files
 * say so; nothing here claims a precision it does not have.
 */
class DeckTextExporter
{
    public const FORMATS = [
        'speaker_notes_txt', 'speaker_notes_md', 'speaker_notes_docx',
        'narration_script', 'subtitles_srt', 'subtitles_vtt', 'transcript',
    ];

    /** Formats built from the narration script, not the speaker notes. */
    public const NEEDS_NARRATION = ['narration_script', 'subtitles_srt', 'subtitles_vtt', 'transcript'];

    public function __construct(private NarrationTiming $timing) {}

    public static function hasNarration(array $def, string $language): bool
    {
        foreach ($def['slides'] ?? [] as $s) {
            if (empty($s['hidden']) && NarrationTiming::script($s, $language) !== null) {
                return true;
            }
        }

        return false;
    }

    /** @return array{path:string, filename:string, mime:string, metrics:array} */
    public function export(string $format, array $def, string $dir, string $base, string $language): array
    {
        $title = (string) ($def['meta']['title'] ?? $def['title'] ?? 'Presentation');
        $timeline = $this->timing->build($def, $language);
        $metrics = ['language' => $language, 'timing' => $timeline['timing'], 'estimated_seconds' => $timeline['total_seconds'], 'slides' => count($timeline['slides'])];

        if (in_array($format, self::NEEDS_NARRATION, true) && ! self::hasNarration($def, $language)) {
            throw new ExportException('no_narration', "This deck has no narration script in \"{$language}\" yet. Add one per slide (genui_update set_narration) and export again.");
        }

        [$ext, $mime, $body] = match ($format) {
            'speaker_notes_txt' => ['speaker-notes.txt', 'text/plain; charset=utf-8', $this->notesText($def, $title, $timeline)],
            'speaker_notes_md' => ['speaker-notes.md', 'text/markdown; charset=utf-8', $this->notesMarkdown($def, $title, $timeline)],
            'speaker_notes_docx' => ['speaker-notes.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null],
            'narration_script' => ["narration-{$language}.md", 'text/markdown; charset=utf-8', $this->scriptMarkdown($title, $timeline)],
            'subtitles_srt' => ["subtitles-{$language}.srt", 'application/x-subrip; charset=utf-8', $this->srt($timeline)],
            'subtitles_vtt' => ["subtitles-{$language}.vtt", 'text/vtt; charset=utf-8', $this->vtt($timeline)],
            'transcript' => ["transcript-{$language}.txt", 'text/plain; charset=utf-8', $this->transcript($title, $timeline)],
        };

        $path = "{$dir}/{$base}-{$ext}";
        if ($format === 'speaker_notes_docx') {
            $this->notesDocx($def, $title, $timeline, $path, $language);
        } else {
            file_put_contents($path, $body);
        }

        return ['path' => $path, 'filename' => "{$base}-{$ext}", 'mime' => $mime, 'metrics' => $metrics];
    }

    /** Slide → audio/timing map for players and packages (§58). */
    public function syncManifest(array $def, string $language, ?string $documentId = null): array
    {
        $t = $this->timing->build($def, $language);

        return [
            'presentation_id' => $documentId,
            'language' => $language,
            'timing' => $t['timing'],
            'total_seconds' => $t['total_seconds'],
            'slides' => array_map(fn ($s) => [
                'slide_id' => $s['slide_id'], 'number' => $s['number'], 'audio_ref' => null,
                'start' => $s['start'], 'end' => $s['end'], 'duration_seconds' => $s['duration_seconds'],
                'transition' => $s['transition'], 'advance' => $s['advance'],
            ], $t['slides']),
        ];
    }

    // ── speaker notes ──────────────────────────────────────────────────

    /** @return list<array{number:int, title:string, notes:?string, hidden:bool, seconds:?float}> */
    private function notesRows(array $def, array $timeline): array
    {
        $byId = array_column($timeline['slides'], null, 'slide_id');
        $rows = [];
        foreach ($def['slides'] ?? [] as $i => $s) {
            $notes = isset($s['notes']) && trim((string) $s['notes']) !== '' ? trim((string) $s['notes']) : null;
            $rows[] = [
                'number' => $i + 1,
                'title' => (string) ($s['title'] ?? 'Slide '.($i + 1)),
                'notes' => $notes,
                'hidden' => ! empty($s['hidden']),
                'seconds' => $byId[$s['id']]['duration_seconds'] ?? null,
            ];
        }

        return $rows;
    }

    private function notesText(array $def, string $title, array $timeline): string
    {
        $out = [$title, 'Speaker notes', self::durationLine($timeline), ''];
        foreach ($this->notesRows($def, $timeline) as $r) {
            $out[] = str_repeat('-', 60);
            $out[] = "Slide {$r['number']}: {$r['title']}".($r['hidden'] ? ' (hidden)' : '').($r['seconds'] ? ', about '.self::clock($r['seconds']) : '');
            $out[] = '';
            $out[] = $r['notes'] ?? '(No notes for this slide.)';
            $out[] = '';
        }

        return implode("\n", $out);
    }

    private function notesMarkdown(array $def, string $title, array $timeline): string
    {
        $out = ['# '.self::md($title), '', 'Speaker notes. '.self::durationLine($timeline), ''];
        foreach ($this->notesRows($def, $timeline) as $r) {
            $out[] = "## Slide {$r['number']}: ".self::md($r['title']).($r['hidden'] ? ' (hidden)' : '');
            if ($r['seconds']) {
                $out[] = '';
                $out[] = '_About '.self::clock($r['seconds']).'_';
            }
            $out[] = '';
            $out[] = $r['notes'] !== null ? self::md($r['notes']) : '_No notes for this slide._';
            $out[] = '';
        }

        return implode("\n", $out);
    }

    /** A minimal, valid WordprocessingML document; Arabic paragraphs run right-to-left. */
    private function notesDocx(array $def, string $title, array $timeline, string $path, string $language): void
    {
        $p = function (string $text, ?string $style = null, bool $italic = false) use ($language): string {
            $rtl = $language === 'ar' || preg_match('/\p{Arabic}/u', $text);
            $ppr = ($style ? "<w:pStyle w:val=\"{$style}\"/>" : '').($rtl ? '<w:bidi/>' : '');
            $runs = [];
            foreach (explode("\n", $text) as $i => $line) {
                $runs[] = ($i ? '<w:r><w:br/></w:r>' : '').'<w:r><w:rPr>'.($italic ? '<w:i/>' : '').($rtl ? '<w:rtl/>' : '').'</w:rPr><w:t xml:space="preserve">'
                    .htmlspecialchars($line, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</w:t></w:r>';
            }

            return '<w:p>'.($ppr ? "<w:pPr>{$ppr}</w:pPr>" : '').implode('', $runs).'</w:p>';
        };

        $body = [$p($title, 'Title'), $p('Speaker notes. '.self::durationLine($timeline), null, true)];
        foreach ($this->notesRows($def, $timeline) as $r) {
            $body[] = $p("Slide {$r['number']}: {$r['title']}".($r['hidden'] ? ' (hidden)' : ''), 'Heading1');
            if ($r['seconds']) {
                $body[] = $p('About '.self::clock($r['seconds']), null, true);
            }
            foreach (preg_split('/\n{2,}/', $r['notes'] ?? 'No notes for this slide.') as $para) {
                $body[] = $p($para);
            }
        }

        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            .'<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:cs="Arial"/><w:sz w:val="22"/></w:rPr></w:rPrDefault>'
            .'<w:pPrDefault><w:pPr><w:spacing w:after="120" w:line="300" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
            .'<w:style w:type="paragraph" w:styleId="Title"><w:name w:val="Title"/><w:pPr><w:spacing w:after="80"/></w:pPr><w:rPr><w:b/><w:sz w:val="40"/><w:color w:val="1E2C4F"/></w:rPr></w:style>'
            .'<w:style w:type="paragraph" w:styleId="Heading1"><w:name w:val="heading 1"/><w:pPr><w:keepNext/><w:spacing w:before="360" w:after="80"/><w:pBdr><w:top w:val="single" w:sz="6" w:space="8" w:color="D8B25F"/></w:pBdr></w:pPr><w:rPr><w:b/><w:sz w:val="28"/><w:color w:val="1E2C4F"/></w:rPr></w:style>'
            .'</w:styles>';

        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            .'<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
            .'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            .'</Relationships>');
        $zip->addFromString('word/_rels/document.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>');
        $zip->addFromString('word/styles.xml', $styles);
        $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            .implode('', $body)
            .'<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1440" w:right="1440" w:bottom="1440" w:left="1440" w:header="708" w:footer="708" w:gutter="0"/></w:sectPr>'
            .'</w:body></w:document>');
        $zip->close();
    }

    // ── narration, subtitles, transcript ────────────────────────────────

    private function scriptMarkdown(string $title, array $timeline): string
    {
        $out = ['# '.self::md($title), '', "Narration script ({$timeline['language']}). ".self::durationLine($timeline).' Review and edit before generating audio.', ''];
        foreach ($timeline['slides'] as $s) {
            $out[] = "## Slide {$s['number']}: ".self::md((string) ($s['title'] ?? ''));
            $out[] = '';
            $out[] = $s['script'] !== null ? self::md($s['script']) : '_No narration for this slide; it holds for '.self::clock($s['duration_seconds']).'._';
            $out[] = '';
        }

        return implode("\n", $out);
    }

    private function srt(array $timeline): string
    {
        $n = 0;
        $out = [];
        foreach ($this->allCues($timeline) as $c) {
            $out[] = (string) ++$n;
            $out[] = self::stamp($c['start'], ',').' --> '.self::stamp($c['end'], ',');
            $out[] = $c['text'];
            $out[] = '';
        }

        return implode("\r\n", $out);
    }

    private function vtt(array $timeline): string
    {
        $out = ['WEBVTT', '', 'NOTE', 'Timing is '.$timeline['timing'].' from script length at '.$timeline['wpm'].' words per minute; it will be replaced by measured timing once narration audio exists.', ''];
        foreach ($timeline['slides'] as $s) {
            foreach ($s['cues'] as $i => $c) {
                $out[] = "{$s['slide_id']}-".($i + 1);
                $out[] = self::stamp($c['start'], '.').' --> '.self::stamp($c['end'], '.').($timeline['language'] === 'ar' ? ' align:right' : '');
                $out[] = str_replace('-->', '->', $c['text']);
                $out[] = '';
            }
        }

        return implode("\n", $out);
    }

    private function transcript(string $title, array $timeline): string
    {
        $out = [$title, 'Transcript ('.$timeline['language'].')', ''];
        foreach ($timeline['slides'] as $s) {
            if ($s['script'] === null) {
                continue;
            }
            $out[] = '['.self::clock($s['start']).'] Slide '.$s['number'].($s['title'] ? ": {$s['title']}" : '');
            $out[] = $s['script'];
            $out[] = '';
        }

        return implode("\n", $out);
    }

    /** @return list<array{start:float,end:float,text:string}> */
    private function allCues(array $timeline): array
    {
        return array_merge(...array_map(fn ($s) => $s['cues'], $timeline['slides']) ?: [[]]);
    }

    // ── helpers ─────────────────────────────────────────────────────────

    private static function durationLine(array $timeline): string
    {
        return 'Estimated running time '.self::clock($timeline['total_seconds']).'.';
    }

    public static function clock(float $seconds): string
    {
        $s = (int) round($seconds);

        return $s >= 3600 ? sprintf('%d:%02d:%02d', intdiv($s, 3600), intdiv($s % 3600, 60), $s % 60) : sprintf('%d:%02d', intdiv($s, 60), $s % 60);
    }

    public static function stamp(float $seconds, string $sep): string
    {
        $ms = (int) round($seconds * 1000);

        return sprintf('%02d:%02d:%02d%s%03d', intdiv($ms, 3600000), intdiv($ms % 3600000, 60000), intdiv($ms % 60000, 1000), $sep, $ms % 1000);
    }

    /** Escape Markdown control characters at line starts so notes never become headings or lists by accident. */
    private static function md(string $s): string
    {
        return preg_replace('/^([#>\-+*]|\d+\.)/m', '\\\\$1', $s) ?? $s;
    }
}
