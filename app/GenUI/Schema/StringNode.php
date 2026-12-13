<?php

namespace App\GenUI\Schema;

class StringNode extends Node
{
    public const ID_PATTERN = '/^[A-Za-z][A-Za-z0-9_\-]{0,63}$/';

    private int $min = 0;

    private int $max = 500;

    private ?string $pattern = null;

    private ?string $format = null;

    private bool $multiline = false;

    public function min(int $min): static
    {
        $this->min = $min;

        return $this;
    }

    public function max(int $max): static
    {
        $this->max = $max;

        return $this;
    }

    public function pattern(string $regex): static
    {
        $this->pattern = $regex;

        return $this;
    }

    /** Multiline text: newlines and tabs allowed, other control characters still rejected. */
    public function multiline(bool $multiline = true): static
    {
        $this->multiline = $multiline;

        return $this;
    }

    /** id | date | datetime | color | locale */
    public function format(string $format): static
    {
        $this->format = $format;
        if ($format === 'id') {
            $this->pattern = self::ID_PATTERN;
            $this->max = min($this->max, 64);
        }

        return $this;
    }

    protected function check(mixed $value, string $path, Errors $errors): mixed
    {
        if (! is_string($value)) {
            $errors->add($path, 'type', 'must be a string, got '.self::typeName($value));

            return $value;
        }
        if (! mb_check_encoding($value, 'UTF-8')) {
            $errors->add($path, 'encoding', 'must be valid UTF-8');

            return $value;
        }
        $len = mb_strlen($value);
        if ($len < $this->min) {
            $errors->add($path, 'min_length', "must be at least {$this->min} characters");
        }
        if ($len > $this->max) {
            $errors->add($path, 'max_length', "must be at most {$this->max} characters (got {$len})",
                'Shorten the text, or move detail into another component or into speaker notes.');
        }
        $controls = $this->multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u' : '/[\x00-\x1F\x7F]/u';
        if (preg_match($controls, $value)) {
            $errors->add($path, 'control_chars', 'contains control characters');
        }
        if ($this->pattern !== null && ! preg_match($this->pattern, $value)) {
            $hint = $this->format === 'id'
                ? 'Use a letter followed by letters, digits, "_" or "-" (max 64).'
                : null;
            $errors->add($path, 'pattern', 'has an invalid format', $hint);
        }
        if ($this->format === 'date' && ! self::isDate($value)) {
            $errors->add($path, 'format', 'must be a date in YYYY-MM-DD format');
        }
        if ($this->format === 'datetime' && strtotime($value) === false) {
            $errors->add($path, 'format', 'must be an ISO-8601 date-time');
        }
        if ($this->format === 'color' && ! preg_match('/^#[0-9A-Fa-f]{6}$/', $value)) {
            $errors->add($path, 'format', 'must be a #RRGGBB colour');
        }

        return $value;
    }

    public static function isDate(string $value): bool
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    protected function schema(): array
    {
        $s = ['type' => 'string'];
        if ($this->min > 0) {
            $s['minLength'] = $this->min;
        }
        $s['maxLength'] = $this->max;
        if ($this->pattern !== null) {
            $s['pattern'] = trim($this->pattern, '/');
        }
        if (in_array($this->format, ['date', 'date-time'], true) || $this->format === 'datetime') {
            $s['format'] = $this->format === 'datetime' ? 'date-time' : 'date';
        }

        return $s;
    }
}
