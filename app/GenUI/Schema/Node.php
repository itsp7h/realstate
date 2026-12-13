<?php

namespace App\GenUI\Schema;

/**
 * One node of the GenUI schema DSL.
 *
 * A node does two jobs from one declaration: it validates untrusted input
 * (an AI-authored definition) and it emits JSON Schema for discovery, so the
 * contract an AI client reads can never drift from the one the server
 * enforces. Kept deliberately small — only what GenUI definitions need.
 */
abstract class Node
{
    protected ?string $description = null;

    protected bool $nullable = false;

    protected mixed $default = null;

    protected bool $hasDefault = false;

    protected ?array $examples = null;

    public function describe(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function nullable(bool $nullable = true): static
    {
        $this->nullable = $nullable;

        return $this;
    }

    public function default(mixed $value): static
    {
        $this->default = $value;
        $this->hasDefault = true;

        return $this;
    }

    public function examples(array $examples): static
    {
        $this->examples = $examples;

        return $this;
    }

    public function hasDefault(): bool
    {
        return $this->hasDefault;
    }

    public function getDefault(): mixed
    {
        return $this->default;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    /**
     * Validate $value at $path, recording problems in $errors. Returns the
     * value with defaults applied (only meaningful for objects/arrays).
     */
    public function validate(mixed $value, string $path, Errors $errors): mixed
    {
        if ($value === null) {
            if (! $this->nullable) {
                $errors->add($path, 'type', 'must not be null');
            }

            return null;
        }

        return $this->check($value, $path, $errors);
    }

    abstract protected function check(mixed $value, string $path, Errors $errors): mixed;

    /** @return array<string, mixed> */
    abstract protected function schema(): array;

    /**
     * JSON Schema for this node. $compact drops descriptions and examples to
     * keep discovery payloads small for an AI client's context window.
     *
     * @return array<string, mixed>
     */
    public function toJsonSchema(bool $compact = false): array
    {
        $schema = $this->schema();

        if ($this->nullable && isset($schema['type'])) {
            $schema['type'] = array_values(array_unique(array_merge((array) $schema['type'], ['null'])));
        }
        if (! $compact && $this->description !== null) {
            $schema = ['description' => $this->description] + $schema;
        }
        if ($this->hasDefault) {
            $schema['default'] = $this->default;
        }
        if (! $compact && $this->examples !== null) {
            $schema['examples'] = $this->examples;
        }

        return $schema;
    }

    protected static function typeName(mixed $value): string
    {
        return match (true) {
            is_array($value) => array_is_list($value) ? 'array' : 'object',
            is_string($value) => 'string',
            is_int($value) => 'integer',
            is_float($value) => 'number',
            is_bool($value) => 'boolean',
            default => get_debug_type($value),
        };
    }
}
