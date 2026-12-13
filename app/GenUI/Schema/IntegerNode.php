<?php

namespace App\GenUI\Schema;

class IntegerNode extends Node
{
    public function __construct(private ?int $min = null, private ?int $max = null) {}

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

    protected function check(mixed $value, string $path, Errors $errors): mixed
    {
        if (is_float($value) && floor($value) === $value) {
            $value = (int) $value;
        }
        if (! is_int($value)) {
            $errors->add($path, 'type', 'must be an integer, got '.self::typeName($value));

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
        $s = ['type' => 'integer'];
        if ($this->min !== null) {
            $s['minimum'] = $this->min;
        }
        if ($this->max !== null) {
            $s['maximum'] = $this->max;
        }

        return $s;
    }
}
