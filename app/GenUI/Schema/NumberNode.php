<?php

namespace App\GenUI\Schema;

class NumberNode extends Node
{
    public function __construct(private ?float $min = null, private ?float $max = null) {}

    public function min(float $min): static
    {
        $this->min = $min;

        return $this;
    }

    public function max(float $max): static
    {
        $this->max = $max;

        return $this;
    }

    protected function check(mixed $value, string $path, Errors $errors): mixed
    {
        if (! is_int($value) && ! is_float($value)) {
            $errors->add($path, 'type', 'must be a number, got '.self::typeName($value));

            return $value;
        }
        if (is_float($value) && ! is_finite($value)) {
            $errors->add($path, 'type', 'must be a finite number');

            return $value;
        }
        if ($this->min !== null && $value < $this->min) {
            $errors->add($path, 'minimum', "must be ≥ {$this->min}");
        }
        if ($this->max !== null && $value > $this->max) {
            $errors->add($path, 'maximum', "must be ≤ {$this->max}");
        }

        return $value;
    }

    protected function schema(): array
    {
        $s = ['type' => 'number'];
        if ($this->min !== null) {
            $s['minimum'] = $this->min;
        }
        if ($this->max !== null) {
            $s['maximum'] = $this->max;
        }

        return $s;
    }
}
