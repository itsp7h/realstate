<?php

namespace App\GenUI\Data;

/**
 * Exact decimal arithmetic on numeric strings (bcmath). Money never passes
 * through a float inside GenUI: 0.1 + 0.2 must be 0.300, not 0.30000000000000004,
 * when a BHD total is printed to three decimals on a board report.
 */
final class Decimal
{
    private const WORK_SCALE = 10;

    /** Round-half-away-from-zero to $scale places, returned as a string. */
    public static function of(mixed $value, int $scale = 3): string
    {
        $n = self::normalise($value);

        return self::round($n, $scale);
    }

    public static function normalise(mixed $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_float($value)) {
            if (! is_finite($value)) {
                return '0';
            }
            // 15 significant digits is what a double reliably holds.
            $s = sprintf('%.15F', $value);

            return rtrim(rtrim($s, '0'), '.') ?: '0';
        }
        $s = trim((string) $value);
        if ($s === '' || ! is_numeric($s)) {
            return '0';
        }
        if (stripos($s, 'e') !== false) {
            return self::normalise((float) $s);
        }

        return $s;
    }

    public static function round(string $n, int $scale): string
    {
        $n = self::normalise($n);
        $half = '0.'.str_repeat('0', $scale).'5';
        $r = str_starts_with($n, '-')
            ? bcsub($n, $half, $scale)
            : bcadd($n, $half, $scale);

        // bcadd truncates; adding half then truncating == half-away-from-zero.
        if ($r === '-0'.($scale > 0 ? '.'.str_repeat('0', $scale) : '')) {
            $r = ltrim($r, '-');
        }

        return $r;
    }

    public static function add(mixed $a, mixed $b): string
    {
        return bcadd(self::normalise($a), self::normalise($b), self::WORK_SCALE);
    }

    public static function sub(mixed $a, mixed $b): string
    {
        return bcsub(self::normalise($a), self::normalise($b), self::WORK_SCALE);
    }

    public static function mul(mixed $a, mixed $b): string
    {
        return bcmul(self::normalise($a), self::normalise($b), self::WORK_SCALE);
    }

    /** Division; null when dividing by zero (shown as "—", never as infinity or 0). */
    public static function div(mixed $a, mixed $b): ?string
    {
        $d = self::normalise($b);
        if (bccomp($d, '0', self::WORK_SCALE) === 0) {
            return null;
        }

        return bcdiv(self::normalise($a), $d, self::WORK_SCALE);
    }

    public static function cmp(mixed $a, mixed $b): int
    {
        return bccomp(self::normalise($a), self::normalise($b), self::WORK_SCALE);
    }

    /** @param iterable<mixed> $values */
    public static function sum(iterable $values): string
    {
        $t = '0';
        foreach ($values as $v) {
            if ($v !== null && $v !== '') {
                $t = bcadd($t, self::normalise($v), self::WORK_SCALE);
            }
        }

        return $t;
    }
}
