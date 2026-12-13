<?php

namespace App\GenUI\Schema;

/**
 * One of several shapes. With a resolver the branch is picked up front (e.g.
 * by a discriminator key or the PHP type), so errors come from the branch the
 * author meant rather than from every branch at once.
 */
class UnionNode extends Node
{
    /**
     * @param  array<string, Node>  $branches
     * @param  (callable(mixed): ?string)|null  $resolver
     */
    public function __construct(private array $branches, private $resolver = null) {}

    protected function check(mixed $value, string $path, Errors $errors): mixed
    {
        if ($this->resolver !== null) {
            $key = ($this->resolver)($value);
            if ($key === null || ! isset($this->branches[$key])) {
                $errors->add($path, 'type', 'does not match any allowed shape ('.implode(', ', array_keys($this->branches)).')');

                return $value;
            }

            return $this->branches[$key]->validate($value, $path, $errors);
        }

        foreach ($this->branches as $branch) {
            $probe = new Errors;
            $result = $branch->validate($value, $path, $probe);
            if ($probe->isEmpty()) {
                return $result;
            }
        }
        $errors->add($path, 'type', 'does not match any allowed shape ('.implode(', ', array_keys($this->branches)).')');

        return $value;
    }

    protected function schema(): array
    {
        return [];
    }

    public function toJsonSchema(bool $compact = false): array
    {
        $s = parent::toJsonSchema($compact);
        $s['oneOf'] = array_values(array_map(fn (Node $n) => $n->toJsonSchema($compact), $this->branches));

        return $s;
    }
}
