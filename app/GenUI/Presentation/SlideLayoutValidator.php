<?php

namespace App\GenUI\Presentation;

use App\GenUI\Components\ComponentRegistry;
use App\GenUI\Schema\Errors;

/**
 * Deterministic slide-geometry checks (§48). Works on the normalised frames
 * of a logical 1920-wide canvas, so results are the same in the studio, the
 * player, the PDF and the PPTX.
 *
 * It detects and explains; it never silently shrinks text. When content does
 * not fit, the hint tells the author to enlarge the frame, cut words, move
 * detail into speaker notes, or split the slide.
 */
class SlideLayoutValidator
{
    public const CANVAS_W = 1920;

    public const SAFE_MARGIN = 0.035;

    /** Decorative / connective elements that may overlap or bleed. */
    public const LAYERABLE = ['shape', 'connector', 'image', 'icon'];

    /**
     * Font sizes (px on the 1920 canvas) the renderer uses for text-bearing
     * slide primitives — kept in step with resources/css/genui/slides.css.
     */
    private const TEXT_SIZES = [
        'text_block' => ['xs' => 22, 's' => 28, 'm' => 34, 'l' => 44, 'xl' => 60, 'display' => 92],
        'statement' => ['m' => 56, 'l' => 72, 'xl' => 96],
    ];

    private const AVG_CHAR_EM = 0.52;     // average glyph advance for the UI sans at regular weight

    private const LINE_HEIGHT = 1.22;

    public function __construct(private ComponentRegistry $components) {}

    public static function canvasHeight(string $ratio): int
    {
        [$w, $h] = array_map('intval', explode(':', $ratio) + [1 => 9]);

        return (int) round(self::CANVAS_W * $h / max(1, $w));
    }

    public function check(array $slide, string $path, string $ratio, Errors $errors): array
    {
        $h = self::canvasHeight($ratio);
        $elements = $slide['elements'] ?? [];
        $grid = ($slide['layout']['type'] ?? 'freeform') === 'grid';
        $boxes = [];
        $ids = [];
        $contentCount = 0;
        $words = 0;

        foreach ($elements as $i => $el) {
            if (! is_array($el)) {
                continue;
            }
            $p = "{$path}.elements[{$i}]";
            $type = (string) ($el['type'] ?? '');
            $ids[$el['id'] ?? ''] = true;
            $layerable = in_array($type, self::LAYERABLE, true);
            if (! $layerable) {
                $contentCount++;
            }
            $words += $this->visibleWords($el);

            // A connector is drawn between its endpoints' frames; it has none of its own.
            if ($type === 'connector') {
                continue;
            }

            if ($grid) {
                if (! isset($el['area']) && ! isset($el['frame'])) {
                    $errors->add($p, 'placement', 'on a grid slide every element needs "area" (or a "frame")');
                }
                if (isset($el['area'])) {
                    $a = $el['area'];
                    $cols = (int) ($slide['layout']['columns'] ?? 12);
                    $rows = (int) ($slide['layout']['rows'] ?? 6);
                    if (($a['col'] ?? 1) + ($a['col_span'] ?? 1) - 1 > $cols || ($a['row'] ?? 1) + ($a['row_span'] ?? 1) - 1 > $rows) {
                        $errors->add("{$p}.area", 'out_of_grid', "area exceeds the {$cols}×{$rows} grid");
                    }
                    $boxes[] = [$el, $p, $this->areaToFrame($a, $cols, $rows), $layerable];
                }
            } elseif (! isset($el['frame'])) {
                $errors->add($p, 'placement', 'every element on a freeform slide needs a "frame" {x,y,w,h}');

                continue;
            }

            if (! isset($el['frame'])) {
                continue;
            }
            $f = $el['frame'];
            $boxes[] = [$el, $p, $f, $layerable];

            // Bounds: content stays inside the safe area; decoration may bleed.
            $right = $f['x'] + $f['w'];
            $bottom = $f['y'] + $f['h'];
            if ($f['x'] < -0.001 || $f['y'] < -0.001 || $right > 1.001 || $bottom > 1.001) {
                if (! $layerable) {
                    $errors->add("{$p}.frame", 'out_of_bounds', 'element extends beyond the slide', 'Keep x+w ≤ 1 and y+h ≤ 1.');
                }
            } elseif (! $layerable && ($f['x'] < self::SAFE_MARGIN - 0.001 || $f['y'] < self::SAFE_MARGIN - 0.001
                || $right > 1 - self::SAFE_MARGIN + 0.001 || $bottom > 1 - self::SAFE_MARGIN + 0.001)) {
                $errors->warn("{$p}.frame", 'unsafe_margin', 'content sits inside the outer 3.5% margin, which projectors may crop');
            }

            // Minimum useful size from the component spec.
            $spec = $this->components->get($type);
            $min = $spec?->layout['min_frame'] ?? null;
            if ($min && ($min['w'] > $f['w'] + 0.0001 || $min['h'] > $f['h'] + 0.0001)) {
                $errors->add("{$p}.frame", 'too_small', sprintf('%s needs at least %.0f%% × %.0f%% of the slide', $type, $min['w'] * 100, $min['h'] * 100),
                    'Enlarge the frame or use a simpler component.');
            }

            $this->checkTextFit($el, $f, $h, $p, $errors);
        }

        // Overlap between content elements (decoration may sit under content).
        for ($a = 0; $a < count($boxes); $a++) {
            for ($b = $a + 1; $b < count($boxes); $b++) {
                [$ea, $pa, $fa, $la] = $boxes[$a];
                [$eb, $pb, $fb, $lb] = $boxes[$b];
                if ($la || $lb) {
                    continue;
                }
                $ix = max(0, min($fa['x'] + $fa['w'], $fb['x'] + $fb['w']) - max($fa['x'], $fb['x']));
                $iy = max(0, min($fa['y'] + $fa['h'], $fb['y'] + $fb['h']) - max($fa['y'], $fb['y']));
                if ($ix * $iy > 0.0004) {
                    $errors->add("{$pb}.frame", 'overlap', 'overlaps "'.($ea['id'] ?? '?').'"',
                        'Move or resize one of them; only shapes, images, icons and connectors may sit under other content.');
                }
            }
        }

        foreach ($elements as $i => $el) {
            if (($el['type'] ?? null) === 'connector') {
                foreach (['from', 'to'] as $end) {
                    $target = $el['props'][$end] ?? null;
                    if ($target !== null && ! isset($ids[$target])) {
                        $errors->add("{$path}.elements[{$i}].props.{$end}", 'unknown_element', "no element \"{$target}\" on this slide");
                    }
                }
            }
        }

        if ($contentCount > 8) {
            $errors->warn($path, 'dense', "{$contentCount} content elements on one slide", 'Split the slide or move detail to speaker notes.');
        }
        if ($words > 90) {
            $errors->warn($path, 'wordy', "about {$words} visible words", 'Slides should carry one message; put the rest in notes or narration.');
        }

        return ['content_elements' => $contentCount, 'visible_words' => $words];
    }

    private function areaToFrame(array $a, int $cols, int $rows): array
    {
        $m = self::SAFE_MARGIN;
        $cw = (1 - 2 * $m) / max(1, $cols);
        $rh = (1 - 2 * $m) / max(1, $rows);

        return [
            'x' => $m + (($a['col'] ?? 1) - 1) * $cw,
            'y' => $m + (($a['row'] ?? 1) - 1) * $rh,
            'w' => ($a['col_span'] ?? 1) * $cw,
            'h' => ($a['row_span'] ?? 1) * $rh,
        ];
    }

    private function visibleWords(array $el): int
    {
        $text = [];
        $props = is_array($el['props'] ?? null) ? $el['props'] : [];
        array_walk_recursive($props, function ($v, $k) use (&$text) {
            if (is_string($v) && in_array($k, ['text', 'title', 'subtitle', 'headline', 'label', 'detail', 'context', 'caption', 'body'], true)) {
                $text[] = $v;
            }
        });
        $joined = trim(implode(' ', $text));

        return $joined === '' ? 0 : count(preg_split('/\s+/u', $joined));
    }

    private function checkTextFit(array $el, array $f, int $canvasH, string $p, Errors $errors): void
    {
        $type = $el['type'] ?? '';
        if (! isset(self::TEXT_SIZES[$type])) {
            return;
        }
        $props = $el['props'] ?? [];
        $size = $props['size'] ?? ($type === 'statement' ? 'l' : 'm');
        $px = self::TEXT_SIZES[$type][$size] ?? 34;
        $text = (string) ($props['text'] ?? '');
        if ($text === '') {
            return;
        }

        $width = $f['w'] * self::CANVAS_W;
        $height = $f['h'] * $canvasH;
        $charsPerLine = max(1, (int) floor($width / ($px * self::AVG_CHAR_EM)));
        $lines = 0;
        foreach (preg_split('/\n/u', $text) as $para) {
            $lines += max(1, (int) ceil(mb_strlen(trim($para)) / $charsPerLine));
        }
        $needed = $lines * $px * self::LINE_HEIGHT;
        if ($needed > $height * 1.05) {
            $errors->add("{$p}.props.text", 'text_overflow',
                sprintf('about %d lines at size "%s" need %.0f%% of the slide height but the frame has %.0f%%', $lines, $size, $needed / $canvasH * 100, $f['h'] * 100),
                'Enlarge the frame, use a smaller size, shorten the text, or move detail into speaker notes.');
        }
    }
}
