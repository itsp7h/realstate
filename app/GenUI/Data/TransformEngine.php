<?php

namespace App\GenUI\Data;

use App\GenUI\Components\Props;
use App\GenUI\Schema\Errors;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;

/**
 * Declarative, server-side reshaping of a DataFrame (§22 "permitted
 * operations"). An AI can filter, sort, group, aggregate and derive — it can
 * never run code or SQL. Everything numeric goes through Decimal, so derived
 * money stays exact. Order of operations is fixed and documented:
 *   filter → derive → group_by/aggregate → sort → offset/limit → select
 */
class TransformEngine
{
    public const FILTER_OPS = ['eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'in', 'not_in', 'contains', 'starts_with', 'between', 'is_null', 'not_null'];

    public const AGGREGATES = ['sum', 'avg', 'min', 'max', 'count', 'count_distinct'];

    public const DERIVE_OPS = ['add', 'sub', 'mul', 'div', 'pct', 'pct_change', 'ratio', 'round', 'abs', 'neg', 'cumulative_sum', 'share_of_total', 'rank'];

    public static function schema(): ObjectNode
    {
        $col = Props::column();
        $operand = S::oneOf([
            'column' => $col,
            'number' => S::num(),
        ], fn ($v) => is_string($v) ? 'column' : ((is_int($v) || is_float($v)) ? 'number' : null));

        return S::obj([
            'filter' => S::arr(S::obj([
                'column' => $col,
                'op' => S::enum(self::FILTER_OPS),
                'value' => S::oneOf([
                    'scalar' => S::scalar(200),
                    'list' => S::arr(S::scalar(200), 100),
                ], fn ($v) => is_array($v) ? 'list' : 'scalar'),
            ], ['column', 'op']), 10),
            'derive' => S::arr(S::obj([
                'as' => $col,
                'op' => S::enum(self::DERIVE_OPS),
                'args' => S::arr($operand, 3)->describe('Column names or numbers. pct(a,b)=a/b×100; pct_change(new,old); share_of_total(col); cumulative_sum(col); rank(col).'),
                'label' => S::str(60),
                'type' => S::enum(['integer', 'decimal', 'money', 'percent']),
                'precision' => S::int(0, 6),
            ], ['as', 'op', 'args']), 10),
            'group_by' => S::arr($col, 3),
            'aggregate' => S::arr(S::obj([
                'column' => $col,
                'fn' => S::enum(self::AGGREGATES),
                'as' => $col,
                'label' => S::str(60),
            ], ['fn', 'as']), 10),
            'sort' => S::arr(S::obj([
                'column' => $col,
                'dir' => S::enum(['asc', 'desc']),
            ], ['column']), 4),
            'offset' => S::int(0, 100000),
            'limit' => S::int(1, 5000),
            'select' => S::arr($col, 40),
        ])->describe('Server-side reshaping. Order: filter → derive → group_by/aggregate → sort → offset/limit → select.');
    }

    /**
     * Check column references against the input columns without running.
     *
     * @param  list<Column>  $columns
     * @return list<Column> the output columns
     */
    public function plan(array $columns, array $t, string $path, Errors $errors): array
    {
        $byKey = [];
        foreach ($columns as $c) {
            $byKey[$c->key] = $c;
        }
        $need = function (string $key, string $p) use (&$byKey, $errors) {
            if (! isset($byKey[$key])) {
                $errors->add($p, 'unknown_column', "column \"{$key}\" does not exist here",
                    'Available: '.implode(', ', array_keys($byKey)));

                return false;
            }

            return true;
        };

        foreach ($t['filter'] ?? [] as $i => $f) {
            $need($f['column'], "{$path}.filter[{$i}].column");
        }
        foreach ($t['derive'] ?? [] as $i => $d) {
            $first = null;
            foreach ($d['args'] as $j => $a) {
                if (is_string($a) && $need($a, "{$path}.derive[{$i}].args[{$j}]")) {
                    $first ??= $byKey[$a];
                    if (! $byKey[$a]->isNumeric()) {
                        $errors->add("{$path}.derive[{$i}].args[{$j}]", 'type', "column \"{$a}\" is not numeric");
                    }
                }
            }
            $type = $d['type'] ?? match ($d['op']) {
                'pct', 'pct_change', 'share_of_total' => 'percent',
                'ratio' => 'decimal',
                'rank' => 'integer',
                default => $first?->type ?? 'decimal',
            };
            $byKey[$d['as']] = new Column($d['as'], $d['label'] ?? ucfirst(str_replace('_', ' ', $d['as'])), $type,
                null, $type === 'percent' ? '%' : null, $first?->currency, $d['precision'] ?? null);
        }

        if (! empty($t['group_by']) || ! empty($t['aggregate'])) {
            $out = [];
            foreach ($t['group_by'] ?? [] as $i => $g) {
                if ($need($g, "{$path}.group_by[{$i}]")) {
                    $out[$g] = $byKey[$g];
                }
            }
            foreach ($t['aggregate'] ?? [] as $i => $a) {
                $src = null;
                if (isset($a['column']) && $need($a['column'], "{$path}.aggregate[{$i}].column")) {
                    $src = $byKey[$a['column']];
                    if (in_array($a['fn'], ['sum', 'avg'], true) && ! $src->isNumeric()) {
                        $errors->add("{$path}.aggregate[{$i}].column", 'type', "cannot {$a['fn']} non-numeric column \"{$src->key}\"");
                    }
                } elseif (! in_array($a['fn'], ['count'], true)) {
                    $errors->add("{$path}.aggregate[{$i}].column", 'required', "aggregate {$a['fn']} needs a column");
                }
                $type = match ($a['fn']) {
                    'count', 'count_distinct' => 'integer',
                    'avg' => $src?->type === 'integer' ? 'decimal' : ($src?->type ?? 'decimal'),
                    default => $src?->type ?? 'decimal',
                };
                $out[$a['as']] = new Column($a['as'], $a['label'] ?? ($src ? ucfirst($a['fn']).' of '.$src->label : 'Count'),
                    $type, null, $src?->unit, $src?->currency, $src?->precision);
            }
            $byKey = $out;
        }

        foreach ($t['sort'] ?? [] as $i => $s) {
            $need($s['column'], "{$path}.sort[{$i}].column");
        }
        if (! empty($t['select'])) {
            $sel = [];
            foreach ($t['select'] as $i => $k) {
                if ($need($k, "{$path}.select[{$i}]")) {
                    $sel[$k] = $byKey[$k];
                }
            }
            $byKey = $sel;
        }

        return array_values($byKey);
    }

    public function apply(DataFrame $frame, array $t): DataFrame
    {
        if ($t === []) {
            return $frame;
        }
        $errors = new Errors;
        $columns = $this->plan($frame->columns, $t, 'transform', $errors);
        if (! $errors->isEmpty()) {
            throw new TransformException($errors);
        }

        $rows = $frame->rows;
        $cols = [];
        foreach ($frame->columns as $c) {
            $cols[$c->key] = $c;
        }

        foreach ($t['filter'] ?? [] as $f) {
            $c = $cols[$f['column']];
            $rows = array_values(array_filter($rows, fn ($r) => $this->matches($r[$f['column']] ?? null, $f['op'], $f['value'] ?? null, $c)));
        }

        foreach ($t['derive'] ?? [] as $d) {
            $out = $this->outputColumn($columns, $d['as']) ?? Column::decimal($d['as'], $d['as']);
            $rows = $this->derive($rows, $d, $out);
            $cols[$d['as']] = $out;
        }

        if (! empty($t['group_by']) || ! empty($t['aggregate'])) {
            $rows = $this->group($rows, $t['group_by'] ?? [], $t['aggregate'] ?? [], $columns);
        }

        if (! empty($t['sort'])) {
            $typeOf = [];
            foreach ($columns as $c) {
                $typeOf[$c->key] = $c;
            }
            usort($rows, function ($a, $b) use ($t, $typeOf, $cols) {
                foreach ($t['sort'] as $s) {
                    $col = $typeOf[$s['column']] ?? $cols[$s['column']] ?? null;
                    $cmp = $this->compare($a[$s['column']] ?? null, $b[$s['column']] ?? null, $col);
                    if ($cmp !== 0) {
                        return ($s['dir'] ?? 'asc') === 'desc' ? -$cmp : $cmp;
                    }
                }

                return 0;
            });
        }

        $total = count($rows);
        if (isset($t['offset']) || isset($t['limit'])) {
            $rows = array_slice($rows, $t['offset'] ?? 0, $t['limit'] ?? null);
        }

        $keys = array_map(fn (Column $c) => $c->key, $columns);
        $rows = array_map(function ($r) use ($keys) {
            $o = [];
            foreach ($keys as $k) {
                $o[$k] = $r[$k] ?? null;
            }

            return $o;
        }, $rows);

        return new DataFrame($columns, array_values($rows), array_merge($frame->meta, [
            'provenance' => ($frame->meta['provenance'] ?? 'verified') === 'verified' ? 'derived' : $frame->meta['provenance'],
            'transform' => $t,
            'total_before_limit' => $total,
        ]));
    }

    private function outputColumn(array $columns, string $key): ?Column
    {
        foreach ($columns as $c) {
            if ($c->key === $key) {
                return $c;
            }
        }

        return null;
    }

    private function matches(mixed $v, string $op, mixed $target, Column $c): bool
    {
        if ($op === 'is_null') {
            return $v === null;
        }
        if ($op === 'not_null') {
            return $v !== null;
        }
        if ($v === null) {
            return $op === 'neq' || $op === 'not_in';
        }

        return match ($op) {
            'eq' => $this->compare($v, $target, $c) === 0,
            'neq' => $this->compare($v, $target, $c) !== 0,
            'gt' => $this->compare($v, $target, $c) > 0,
            'gte' => $this->compare($v, $target, $c) >= 0,
            'lt' => $this->compare($v, $target, $c) < 0,
            'lte' => $this->compare($v, $target, $c) <= 0,
            'in' => in_array(true, array_map(fn ($x) => $this->compare($v, $x, $c) === 0, (array) $target), true),
            'not_in' => ! in_array(true, array_map(fn ($x) => $this->compare($v, $x, $c) === 0, (array) $target), true),
            'contains' => mb_stripos((string) $v, (string) $target) !== false,
            'starts_with' => mb_stripos((string) $v, (string) $target) === 0,
            'between' => is_array($target) && count($target) === 2
                && $this->compare($v, $target[0], $c) >= 0 && $this->compare($v, $target[1], $c) <= 0,
            default => false,
        };
    }

    private function compare(mixed $a, mixed $b, ?Column $c): int
    {
        if ($a === null || $b === null) {
            // Nulls sort last whichever direction is asked for the rest.
            return $a === $b ? 0 : ($a === null ? 1 : -1);
        }
        if ($c !== null && $c->isNumeric() && is_numeric($a) && is_numeric($b)) {
            return Decimal::cmp($a, $b);
        }
        if (is_bool($a) || is_bool($b)) {
            return (bool) $a <=> (bool) $b;
        }

        return strnatcasecmp((string) $a, (string) $b);
    }

    private function val(array $row, mixed $arg): ?string
    {
        if (is_string($arg)) {
            $v = $row[$arg] ?? null;

            return $v === null ? null : Decimal::normalise($v);
        }

        return Decimal::normalise($arg);
    }

    private function derive(array $rows, array $d, Column $out): array
    {
        $args = $d['args'];
        $scale = $out->scale();
        $cast = fn (?string $v) => $v === null ? null : ($out->type === 'integer' ? (int) round((float) $v) : Decimal::round($v, $scale));

        if ($d['op'] === 'cumulative_sum') {
            $acc = '0';
            foreach ($rows as &$r) {
                $v = $this->val($r, $args[0]);
                $acc = Decimal::add($acc, $v ?? '0');
                $r[$d['as']] = $cast($acc);
            }

            return $rows;
        }
        if ($d['op'] === 'share_of_total') {
            $total = Decimal::sum(array_map(fn ($r) => $this->val($r, $args[0]), $rows));
            foreach ($rows as &$r) {
                $v = $this->val($r, $args[0]);
                $q = $v === null ? null : Decimal::div($v, $total);
                $r[$d['as']] = $cast($q === null ? null : Decimal::mul($q, 100));
            }

            return $rows;
        }
        if ($d['op'] === 'rank') {
            $vals = array_map(fn ($r) => $this->val($r, $args[0]), $rows);
            $sorted = array_filter($vals, fn ($v) => $v !== null);
            usort($sorted, fn ($a, $b) => Decimal::cmp($b, $a));
            foreach ($rows as $i => &$r) {
                $pos = $vals[$i] === null ? null : array_search(true, array_map(fn ($x) => Decimal::cmp($x, $vals[$i]) === 0, $sorted), true);
                $r[$d['as']] = $pos === null || $pos === false ? null : $pos + 1;
            }

            return $rows;
        }

        foreach ($rows as &$r) {
            $a = $this->val($r, $args[0] ?? null);
            $b = isset($args[1]) ? $this->val($r, $args[1]) : null;
            $v = match ($d['op']) {
                'add' => $a === null || $b === null ? null : Decimal::add($a, $b),
                'sub' => $a === null || $b === null ? null : Decimal::sub($a, $b),
                'mul' => $a === null || $b === null ? null : Decimal::mul($a, $b),
                'div', 'ratio' => $a === null || $b === null ? null : Decimal::div($a, $b),
                'pct' => $a === null || $b === null ? null : (($q = Decimal::div($a, $b)) === null ? null : Decimal::mul($q, 100)),
                'pct_change' => $a === null || $b === null ? null : (($q = Decimal::div(Decimal::sub($a, $b), ltrim($b, '-'))) === null ? null : Decimal::mul($q, 100)),
                'round' => $a,
                'abs' => $a === null ? null : ltrim($a, '-'),
                'neg' => $a === null ? null : Decimal::mul($a, -1),
                default => null,
            };
            if ($d['op'] === 'round' && $v !== null) {
                $v = Decimal::round($v, (int) ($args[1] ?? $scale));
            }
            $r[$d['as']] = $cast($v);
        }

        return $rows;
    }

    /** @param list<Column> $columns output columns */
    private function group(array $rows, array $by, array $aggs, array $columns): array
    {
        $groups = [];
        foreach ($rows as $r) {
            $key = json_encode(array_map(fn ($g) => $r[$g] ?? null, $by));
            $groups[$key] ??= ['key' => array_combine($by, array_map(fn ($g) => $r[$g] ?? null, $by)) ?: [], 'rows' => []];
            $groups[$key]['rows'][] = $r;
        }
        if ($by === [] && $groups === []) {
            $groups['[]'] = ['key' => [], 'rows' => []];
        }

        $out = [];
        foreach ($groups as $g) {
            $o = $g['key'];
            foreach ($aggs as $a) {
                $col = $this->outputColumn($columns, $a['as']);
                $vals = array_values(array_filter(array_map(fn ($r) => isset($a['column']) ? ($r[$a['column']] ?? null) : 1, $g['rows']), fn ($v) => $v !== null));
                $v = match ($a['fn']) {
                    'count' => isset($a['column']) ? count($vals) : count($g['rows']),
                    'count_distinct' => count(array_unique(array_map('strval', $vals))),
                    'sum' => Decimal::sum($vals),
                    'avg' => $vals === [] ? null : Decimal::div(Decimal::sum($vals), count($vals)),
                    'min' => $vals === [] ? null : array_reduce($vals, fn ($c, $x) => $c === null || $this->compare($x, $c, $col) < 0 ? $x : $c),
                    'max' => $vals === [] ? null : array_reduce($vals, fn ($c, $x) => $c === null || $this->compare($x, $c, $col) > 0 ? $x : $c),
                };
                $o[$a['as']] = $col !== null && $v !== null ? $col->cast($v) : $v;
            }
            $out[] = $o;
        }

        return $out;
    }
}
