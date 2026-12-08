<?php

namespace App\GenUI\Publishing;

/**
 * Timeline for a deck's narration (§58/§60) when no audio exists yet.
 *
 * Durations are ESTIMATED from script length and speaking pace; every output
 * built from this says so (`timing: "estimated"`). Once audio is generated
 * the measured durations replace these.
 */
class NarrationTiming
{
    /** Words per minute by language when the deck does not set a pace. */
    private const DEFAULT_WPM = ['en' => 150, 'ar' => 120];

    private const SILENT_SLIDE_SECONDS = 5.0;

    /** Two subtitle lines of at most this many characters. */
    public const LINE_CHARS = 42;

    /**
     * @return array{language:string, timing:string, wpm:int, total_seconds:float, slides:list<array<string,mixed>>}
     */
    public function build(array $def, string $language): array
    {
        $wpm = (int) ($def['settings']['speaking_rate_wpm'] ?? self::DEFAULT_WPM[$language] ?? 140);
        $gap = ((int) ($def['narration']['pause_between_slides_ms'] ?? 600)) / 1000;
        $transition = $def['settings']['transition'] ?? 'fade';

        $t = 0.0;
        $slides = [];
        $number = 0;
        foreach ($def['slides'] ?? [] as $slide) {
            if (! empty($slide['hidden'])) {
                continue;
            }
            $number++;
            $script = self::script($slide, $language);
            $words = $script === null ? 0 : self::words($script);
            $spoken = $words > 0 ? round($words / $wpm * 60, 1) : 0.0;
            $duration = max($spoken, (float) ($slide['duration_seconds'] ?? 0), $words > 0 ? 1.5 : self::SILENT_SLIDE_SECONDS);

            $slides[] = [
                'number' => $number,
                'slide_id' => $slide['id'],
                'title' => $slide['title'] ?? null,
                'script' => $script,
                'words' => $words,
                'start' => round($t, 3),
                'end' => round($t + $duration, 3),
                'duration_seconds' => round($duration, 1),
                'transition' => $slide['transition'] ?? $transition,
                'advance' => $script !== null ? 'after_narration' : 'after_duration',
                'cues' => $script === null ? [] : $this->cues($script, $t, $t + $spoken),
            ];
            $t += $duration + $gap;
        }

        return [
            'language' => $language,
            'timing' => 'estimated',
            'wpm' => $wpm,
            'total_seconds' => round(max(0, $t - $gap), 1),
            'slides' => $slides,
        ];
    }

    public static function script(array $slide, string $language): ?string
    {
        $s = $slide['narration'][$language]['script'] ?? null;

        return is_string($s) && trim($s) !== '' ? trim($s) : null;
    }

    public static function words(string $text): int
    {
        return count(preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }

    /**
     * Split a script into caption cues (sentences, then at most two lines),
     * sharing the spoken time in proportion to their length.
     *
     * @return list<array{start:float, end:float, text:string}>
     */
    public function cues(string $script, float $start, float $end): array
    {
        $chunks = [];
        foreach (preg_split('/(?<=[.!?؟…])\s+/u', $script, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $sentence) {
            // Wrap to single lines first, then pair them: every line fits by construction.
            foreach (array_chunk($this->chunk($sentence, self::LINE_CHARS), 2) as $pair) {
                $chunks[] = implode(' ', $pair);
            }
        }
        $total = array_sum(array_map(fn ($c) => mb_strlen($c), $chunks)) ?: 1;
        $span = max(0.0, $end - $start);
        $out = [];
        $t = $start;
        foreach ($chunks as $c) {
            $d = $span * mb_strlen($c) / $total;
            $out[] = ['start' => round($t, 3), 'end' => round($t + $d, 3), 'text' => $this->lines($c)];
            $t += $d;
        }

        return $out;
    }

    /** @return list<string> pieces of at most $max characters, broken between words */
    private function chunk(string $text, int $max): array
    {
        $out = [];
        $line = '';
        foreach (preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $w) {
            $next = $line === '' ? $w : "{$line} {$w}";
            if (mb_strlen($next) > $max && $line !== '') {
                $out[] = $line;
                $line = $w;
            } else {
                $line = $next;
            }
        }
        if ($line !== '') {
            $out[] = $line;
        }

        return $out;
    }

    /**
     * Break a cue into at most two lines of LINE_CHARS, as evenly as the
     * word breaks allow. A cue that no split can fit stays as the greedy
     * split (the longest word decides), never silently longer than needed.
     */
    private function lines(string $cue): string
    {
        if (mb_strlen($cue) <= self::LINE_CHARS) {
            return $cue;
        }
        $words = explode(' ', $cue);
        $best = null;
        $fallback = null;
        for ($i = 1; $i < count($words); $i++) {
            $a = implode(' ', array_slice($words, 0, $i));
            $b = implode(' ', array_slice($words, $i));
            $longest = max(mb_strlen($a), mb_strlen($b));
            if ($fallback === null || $longest < $fallback[0]) {
                $fallback = [$longest, "{$a}\n{$b}"];
            }
            if ($longest <= self::LINE_CHARS) {
                $score = abs(mb_strlen($a) - mb_strlen($b));
                if ($best === null || $score < $best[0]) {
                    $best = [$score, "{$a}\n{$b}"];
                }
            }
        }

        return ($best ?? $fallback)[1] ?? $cue;
    }
}
