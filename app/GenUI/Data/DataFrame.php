<?php

namespace App\GenUI\Data;

/**
 * The one shape every dataset, transform and binding produces. Small and
 * serialisable: it is what gets frozen into snapshots and shipped to the
 * renderer, the print engine and the PPTX exporter alike.
 */
final class DataFrame
{
    /**
     * @param  list<Column>  $columns
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public array $columns,
        public array $rows,
        public array $meta = [],
    ) {}

    /**
     * Build from raw rows, casting every value through its column.
     *
     * @param  list<Column>  $columns
     * @param  iterable<array<string, mixed>|object>  $rows
     */
    public static function make(array $columns, iterable $rows, array $meta = []): self
    {
        $out = [];
        foreach ($rows as $row) {
            $row = is_object($row) ? (array) $row : $row;
            $r = [];
            foreach ($columns as $c) {
                $r[$c->key] = $c->cast($row[$c->key] ?? null);
            }
            $out[] = $r;
        }

        return new self($columns, $out, $meta);
    }

    public function column(string $key): ?Column
    {
        foreach ($this->columns as $c) {
            if ($c->key === $key) {
                return $c;
            }
        }

        return null;
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_map(fn (Column $c) => $c->key, $this->columns);
    }

    public function count(): int
    {
        return count($this->rows);
    }

    public function withMeta(array $meta): self
    {
        return new self($this->columns, $this->rows, array_merge($this->meta, $meta));
    }

    public function toArray(): array
    {
        return [
            'columns' => array_map(fn (Column $c) => $c->toArray(), $this->columns),
            'rows' => $this->rows,
            'meta' => $this->meta + ['row_count' => count($this->rows)],
        ];
    }

    public static function fromArray(array $a): self
    {
        return new self(
            array_map(fn (array $c) => Column::fromArray($c), $a['columns'] ?? []),
            array_values($a['rows'] ?? []),
            $a['meta'] ?? [],
        );
    }
}
