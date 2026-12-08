<?php

namespace App\GenUI\Schema;

class BooleanNode extends Node
{
    protected function check(mixed $value, string $path, Errors $errors): mixed
    {
        if (! is_bool($value)) {
            $errors->add($path, 'type', 'must be true or false, got '.self::typeName($value));
        }

        return $value;
    }

    protected function schema(): array
    {
        return ['type' => 'boolean'];
    }
}
