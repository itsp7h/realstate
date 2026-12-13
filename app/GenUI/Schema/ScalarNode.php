<?php

namespace App\GenUI\Schema;

/** A JSON scalar (string ≤ max, finite number, bool or null) — used for table cells and filter values. */
class ScalarNode extends Node
{
    public function __construct(private int $maxString = 1000)
    {
        $this->nullable = true;
    }

    protected function check(mixed $value, string $path, Errors $errors): mixed
    {
        if (is_string($value)) {
            if (mb_strlen($value) > $this->maxString) {
                $errors->add($path, 'max_length', "must be at most {$this->maxString} characters");
            }
        } elseif (is_float($value) && ! is_finite($value)) {
            $errors->add($path, 'type', 'must be a finite number');
        } elseif (! is_int($value) && ! is_float($value) && ! is_bool($value)) {
            $errors->add($path, 'type', 'must be a string, number or boolean, got '.self::typeName($value));
        }

        return $value;
    }

    protected function schema(): array
    {
        return ['type' => ['string', 'number', 'boolean', 'null']];
    }
}
