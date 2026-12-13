<?php

namespace App\GenUI\Schema;

class EnumNode extends Node
{
    /** @param list<string|int> $values */
    public function __construct(private array $values) {}

    /** @return list<string|int> */
    public function values(): array
    {
        return $this->values;
    }

    protected function check(mixed $value, string $path, Errors $errors): mixed
    {
        if (! in_array($value, $this->values, true)) {
            $shown = count($this->values) > 24 ? array_slice($this->values, 0, 24) : $this->values;
            $errors->add($path, 'enum', 'must be one of: '.implode(', ', $shown).(count($this->values) > 24 ? ', …' : ''),
                is_string($value) ? self::closest($value, $this->values) : null);
        }

        return $value;
    }

    private static function closest(string $value, array $values): ?string
    {
        $best = null;
        $bestDistance = PHP_INT_MAX;
        foreach ($values as $candidate) {
            if (! is_string($candidate)) {
                continue;
            }
            $d = levenshtein(strtolower($value), strtolower($candidate));
            if ($d < $bestDistance) {
                $bestDistance = $d;
                $best = $candidate;
            }
        }

        return $best !== null && $bestDistance <= max(3, (int) (strlen($value) / 3)) ? "Did you mean \"{$best}\"?" : null;
    }

    protected function schema(): array
    {
        $types = array_values(array_unique(array_map(fn ($v) => is_int($v) ? 'integer' : 'string', $this->values)));

        return ['type' => count($types) === 1 ? $types[0] : $types, 'enum' => $this->values];
    }
}
