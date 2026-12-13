<?php

namespace App\GenUI\Schema;

/**
 * A closed object: unknown keys are errors, not silently ignored. An AI that
 * misspells "subtitle" as "subtitel" learns about it instead of wondering why
 * its subtitle never appears.
 */
class ObjectNode extends Node
{
    /** @var array<string, string> alias => canonical key */
    private array $aliases = [];

    /**
     * @param  array<string, Node>  $properties
     * @param  list<string>  $required
     */
    public function __construct(private array $properties = [], private array $required = [], private bool $additional = false) {}

    /** @return array<string, Node> */
    public function properties(): array
    {
        return $this->properties;
    }

    /** @return list<string> */
    public function requiredKeys(): array
    {
        return $this->required;
    }

    public function with(string $key, Node $node, bool $required = false): static
    {
        $clone = clone $this;
        $clone->properties[$key] = $node;
        if ($required && ! in_array($key, $clone->required, true)) {
            $clone->required[] = $key;
        }

        return $clone;
    }

    public function without(string ...$keys): static
    {
        $clone = clone $this;
        foreach ($keys as $key) {
            unset($clone->properties[$key]);
            $clone->required = array_values(array_diff($clone->required, [$key]));
        }

        return $clone;
    }

    /** Accept $alias as a synonym of $key (it is renamed during validation). */
    public function alias(string $alias, string $key): static
    {
        $this->aliases[$alias] = $key;

        return $this;
    }

    public function allowAdditional(bool $allow = true): static
    {
        $this->additional = $allow;

        return $this;
    }

    protected function check(mixed $value, string $path, Errors $errors): mixed
    {
        if ($value === []) {
            $value = [];
        } elseif (! is_array($value) || array_is_list($value)) {
            $errors->add($path, 'type', 'must be an object, got '.self::typeName($value));

            return $value;
        }

        foreach ($this->aliases as $alias => $key) {
            if (array_key_exists($alias, $value) && ! array_key_exists($key, $value)) {
                $value[$key] = $value[$alias];
                unset($value[$alias]);
            }
        }

        foreach ($this->required as $key) {
            if (! array_key_exists($key, $value)) {
                $errors->add(self::join($path, $key), 'required', 'is required');
            }
        }

        foreach ($value as $key => $item) {
            $key = (string) $key;
            if (! isset($this->properties[$key])) {
                if (! $this->additional) {
                    $errors->add(self::join($path, $key), 'unknown_property', 'is not a recognised property',
                        self::suggest($key, array_keys($this->properties)));
                }

                continue;
            }
            $value[$key] = $this->properties[$key]->validate($item, self::join($path, $key), $errors);
        }

        foreach ($this->properties as $key => $node) {
            if (! array_key_exists($key, $value) && $node->hasDefault()) {
                $value[$key] = $node->getDefault();
            }
        }

        return $value;
    }

    private static function suggest(string $key, array $known): ?string
    {
        $best = null;
        $bestDistance = PHP_INT_MAX;
        foreach ($known as $candidate) {
            $d = levenshtein($key, $candidate);
            if ($d < $bestDistance) {
                $bestDistance = $d;
                $best = $candidate;
            }
        }

        return $best !== null && $bestDistance <= 3
            ? "Did you mean \"{$best}\"?"
            : ($known === [] ? null : 'Allowed: '.implode(', ', array_slice($known, 0, 30)));
    }

    public static function join(string $path, string $key): string
    {
        return $path === '' ? $key : "{$path}.{$key}";
    }

    protected function schema(): array
    {
        return ['type' => 'object'];
    }

    public function toJsonSchema(bool $compact = false): array
    {
        $s = parent::toJsonSchema($compact);
        $props = [];
        foreach ($this->properties as $key => $node) {
            $props[$key] = $node->toJsonSchema($compact);
        }
        if ($props !== []) {
            $s['properties'] = $props;
        }
        if ($this->required !== []) {
            $s['required'] = $this->required;
        }
        $s['additionalProperties'] = $this->additional;

        return $s;
    }
}
