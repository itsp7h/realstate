<?php

namespace App\GenUI\Schema;

class ArrayNode extends Node
{
    private int $min = 0;

    private bool $unique = false;

    public function __construct(private Node $items, private int $max = 100) {}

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

    public function unique(bool $unique = true): static
    {
        $this->unique = $unique;

        return $this;
    }

    public function items(): Node
    {
        return $this->items;
    }

    protected function check(mixed $value, string $path, Errors $errors): mixed
    {
        if (! is_array($value) || (! array_is_list($value) && $value !== [])) {
            $errors->add($path, 'type', 'must be an array, got '.self::typeName($value));

            return $value;
        }
        $n = count($value);
        if ($n < $this->min) {
            $errors->add($path, 'min_items', "must contain at least {$this->min} item(s)");
        }
        if ($n > $this->max) {
            $errors->add($path, 'max_items', "must contain at most {$this->max} items (got {$n})");

            return $value;
        }
        if ($this->unique && count(array_unique(array_map('json_encode', $value))) !== $n) {
            $errors->add($path, 'unique', 'must not contain duplicates');
        }
        foreach ($value as $i => $item) {
            $value[$i] = $this->items->validate($item, "{$path}[{$i}]", $errors);
        }

        return $value;
    }

    protected function schema(): array
    {
        $s = ['type' => 'array', 'items' => $this->items->toJsonSchema(true)];
        if ($this->min > 0) {
            $s['minItems'] = $this->min;
        }
        $s['maxItems'] = $this->max;
        if ($this->unique) {
            $s['uniqueItems'] = true;
        }

        return $s;
    }

    public function toJsonSchema(bool $compact = false): array
    {
        $s = parent::toJsonSchema($compact);
        $s['items'] = $this->items->toJsonSchema($compact);

        return $s;
    }
}
