<?php

namespace App\GenUI\Schema;

/** An object used as a dictionary: keys match a pattern, every value one node. */
class MapNode extends Node
{
    public function __construct(private Node $values, private int $max = 50, private string $keyPattern = StringNode::ID_PATTERN) {}

    protected function check(mixed $value, string $path, Errors $errors): mixed
    {
        if ($value === []) {
            return [];
        }
        if (! is_array($value) || array_is_list($value)) {
            $errors->add($path, 'type', 'must be an object keyed by id, got '.self::typeName($value));

            return $value;
        }
        if (count($value) > $this->max) {
            $errors->add($path, 'max_items', "must contain at most {$this->max} entries");

            return $value;
        }
        foreach ($value as $key => $item) {
            $key = (string) $key;
            $p = ObjectNode::join($path, $key);
            if (! preg_match($this->keyPattern, $key)) {
                $errors->add($p, 'pattern', 'key has an invalid format', 'Use a letter followed by letters, digits, "_" or "-".');

                continue;
            }
            $value[$key] = $this->values->validate($item, $p, $errors);
        }

        return $value;
    }

    protected function schema(): array
    {
        return ['type' => 'object', 'propertyNames' => ['pattern' => trim($this->keyPattern, '/')], 'maxProperties' => $this->max];
    }

    public function toJsonSchema(bool $compact = false): array
    {
        $s = parent::toJsonSchema($compact);
        $s['additionalProperties'] = $this->values->toJsonSchema($compact);

        return $s;
    }
}
