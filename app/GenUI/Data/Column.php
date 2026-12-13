<?php

namespace App\GenUI\Data;

/** A typed column of a DataFrame. Money/decimal values travel as exact strings. */
final class Column
{
    public const TYPES = ['string', 'integer', 'decimal', 'money', 'percent', 'date', 'datetime', 'boolean'];

    public const NUMERIC = ['integer', 'decimal', 'money', 'percent'];

    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $type = 'string',
        public readonly ?string $description = null,
        public readonly ?string $unit = null,
        public readonly ?string $currency = null,
        public readonly ?int $precision = null,
    ) {}

    public static function string(string $key, string $label, ?string $description = null): self
    {
        return new self($key, $label, 'string', $description);
    }

    public static function integer(string $key, string $label, ?string $description = null, ?string $unit = null): self
    {
        return new self($key, $label, 'integer', $description, $unit);
    }

    public static function decimal(string $key, string $label, int $precision = 2, ?string $description = null, ?string $unit = null): self
    {
        return new self($key, $label, 'decimal', $description, $unit, null, $precision);
    }

    public static function money(string $key, string $label, string $currency = 'BHD', int $precision = 3, ?string $description = null): self
    {
        return new self($key, $label, 'money', $description, null, $currency, $precision);
    }

    /** Percent values are stored as percentages (12.5 = 12.5 %), not ratios. */
    public static function percent(string $key, string $label, ?string $description = null, int $precision = 1): self
    {
        return new self($key, $label, 'percent', $description, '%', null, $precision);
    }

    public static function date(string $key, string $label, ?string $description = null): self
    {
        return new self($key, $label, 'date', $description);
    }

    public static function datetime(string $key, string $label, ?string $description = null): self
    {
        return new self($key, $label, 'datetime', $description);
    }

    public static function boolean(string $key, string $label, ?string $description = null): self
    {
        return new self($key, $label, 'boolean', $description);
    }

    public function isNumeric(): bool
    {
        return in_array($this->type, self::NUMERIC, true);
    }

    public function scale(): int
    {
        return $this->precision ?? match ($this->type) {
            'money' => 3,
            'percent' => 1,
            'decimal' => 2,
            default => 0,
        };
    }

    /** Normalise a raw PHP value to this column's wire representation. */
    public function cast(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($this->type) {
            'integer' => (int) round((float) $value),
            'decimal', 'money', 'percent' => Decimal::of($value, $this->scale()),
            'boolean' => (bool) $value,
            'date' => $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : substr((string) $value, 0, 10),
            'datetime' => $value instanceof \DateTimeInterface ? $value->format(DATE_ATOM) : (string) $value,
            default => is_scalar($value) ? (string) $value : json_encode($value),
        };
    }

    public function toArray(): array
    {
        return array_filter([
            'key' => $this->key,
            'label' => $this->label,
            'type' => $this->type,
            'description' => $this->description,
            'unit' => $this->unit,
            'currency' => $this->currency,
            'precision' => $this->isNumeric() ? $this->scale() : null,
        ], fn ($v) => $v !== null);
    }

    public static function fromArray(array $a): self
    {
        return new self(
            (string) $a['key'], (string) ($a['label'] ?? $a['key']), (string) ($a['type'] ?? 'string'),
            $a['description'] ?? null, $a['unit'] ?? null, $a['currency'] ?? null,
            isset($a['precision']) ? (int) $a['precision'] : null,
        );
    }
}
