<?php

namespace App\GenUI\Schema;

use Closure;

/** Defers building a node — for recursive structures (layout trees). */
class LazyNode extends Node
{
    private ?Node $node = null;

    public function __construct(private Closure $factory, private string $refName = 'node') {}

    public function node(): Node
    {
        return $this->node ??= ($this->factory)();
    }

    protected function check(mixed $value, string $path, Errors $errors): mixed
    {
        return $this->node()->validate($value, $path, $errors);
    }

    protected function schema(): array
    {
        return ['$ref' => '#/$defs/'.$this->refName];
    }
}
