<?php

namespace App\GenUI\Definition;

use App\GenUI\Components\ComponentRegistry;
use App\GenUI\Components\ComponentSpec;
use App\GenUI\Data\Column;
use App\GenUI\Data\DatasetRegistry;
use App\GenUI\Data\TransformEngine;
use App\GenUI\Schema\ArrayNode;
use App\GenUI\Schema\ColumnNode;
use App\GenUI\Schema\Errors;
use App\GenUI\Schema\Node;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\UnionNode;
use App\Models\User;

/**
 * Validates AI-authored definitions — treated as untrusted input (§23).
 *
 *   1. size        → reject oversized payloads before parsing deeper
 *   2. normalise   → shorthand to canonical form (aliases, flat components, ids)
 *   3. structure   → closed schemas (unknown keys are errors)
 *   4. semantics   → registry types, per-component props, bindings, dataset
 *                    permissions and params, column references, limits
 *
 * The same pass serves reports and decks; DeckValidator adds slide geometry.
 */
class DefinitionValidator
{
    /** Props that must name a numeric column (the "value" roles of components). */
    private const NUMERIC_ROLES = ['value', 'y', 'actual', 'target', 'size', 'open', 'close', 'low', 'high', 'value_field', 'compare', 'base', 'max', 'rank', 'total'];

    public function __construct(
        protected ComponentRegistry $components,
        protected DatasetRegistry $datasets,
        protected TransformEngine $transforms,
        protected Normalizer $normalizer,
    ) {}

    public function validateReport(mixed $input, ?User $user = null): ValidationResult
    {
        $errors = new Errors;
        if (! $this->checkSize($input, $errors)) {
            return new ValidationResult(is_array($input) ? $input : [], $errors);
        }
        if (! is_array($input) || array_is_list($input)) {
            $errors->add('$', 'type', 'definition must be a JSON object');

            return new ValidationResult([], $errors);
        }

        $def = $this->normalizer->report($input, $errors);
        $def = Schemas::report()->validate($def, '', $errors);
        if (! isset($def['meta']['title'])) {
            $errors->add('meta.title', 'required', 'is required', 'Give the report a title in meta.title.');
        }

        $bindingColumns = $this->validateBindings($def['data'] ?? [], $user, $errors, 'data');

        $ids = [];
        $count = 0;
        $maxDepth = 0;
        $types = [];
        if (isset($def['layout'])) {
            $this->walkLayout($def['layout'], 'layout', 1, $ids, $count, $maxDepth, $types, $bindingColumns, $def, $errors);
        }

        $limits = config('genui.limits');
        if ($count > $limits['max_components']) {
            $errors->add('layout', 'too_many_components', "has {$count} components; the limit is {$limits['max_components']}",
                'Split the report, or move detail into a data_table.');
        }
        if ($count === 0) {
            $errors->add('layout', 'empty', 'contains no components');
        }

        $this->validateFilters($def, $bindingColumns, $errors);
        $this->validateRefs($def, $ids, $errors);
        $this->designWarnings($types, $count, $errors);

        return new ValidationResult($def, $errors, $bindingColumns, [
            'components' => $count,
            'depth' => $maxDepth,
            'bindings' => count($def['data'] ?? []),
            'types' => array_count_values($types),
        ]);
    }

    protected function checkSize(mixed $input, Errors $errors): bool
    {
        $bytes = strlen((string) json_encode($input));
        $max = (int) config('genui.limits.max_definition_bytes', 262144);
        if ($bytes > $max) {
            $errors->add('$', 'too_large', "definition is {$bytes} bytes; the limit is {$max}",
                'Reference datasets instead of inlining rows, and keep prose short.');

            return false;
        }

        return true;
    }

    /**
     * @return array<string, list<Column>>
     */
    public function validateBindings(array $data, ?User $user, Errors $errors, string $base): array
    {
        $out = [];
        foreach ($data as $id => $b) {
            $path = "{$base}.{$id}";
            if (! is_array($b)) {
                continue;
            }
            $hasDataset = isset($b['dataset']);
            $hasInline = isset($b['inline']);
            if ($hasDataset === $hasInline) {
                $errors->add($path, 'binding_source', 'needs exactly one of "dataset" or "inline"');

                continue;
            }

            if ($hasInline) {
                $cols = [];
                foreach ($b['inline']['columns'] ?? [] as $c) {
                    if (is_array($c) && isset($c['key'])) {
                        $cols[] = Column::fromArray($c + ['type' => 'string']);
                    }
                }
                $this->checkInlineRows($b['inline']['rows'] ?? [], $cols, "{$path}.inline.rows", $errors);
                $out[$id] = $this->planTransform($cols, $b['transform'] ?? [], "{$path}.transform", $errors);
                $errors->warn($path, 'unverified_data', 'inline data is not verified by the server and will be marked "AI-supplied"',
                    'Use a dataset where one exists.');

                continue;
            }

            $dataset = $this->datasets->get($b['dataset']);
            if ($dataset === null) {
                $known = array_keys($this->datasets->all());
                $errors->add("{$path}.dataset", 'unknown_dataset', "dataset \"{$b['dataset']}\" does not exist",
                    self::nearest($b['dataset'], $known) ?? 'Call the dataset catalog tool to list datasets.');

                continue;
            }
            if ($user !== null && ! $dataset->authorize($user)) {
                $errors->add("{$path}.dataset", 'forbidden', "you are not permitted to read \"{$b['dataset']}\"");

                continue;
            }
            $params = $dataset->params()->validate($b['params'] ?? [], "{$path}.params", $errors);
            $out[$id] = $this->planTransform($dataset->columns(), $b['transform'] ?? [], "{$path}.transform", $errors);
        }

        return $out;
    }

    /** @param list<Column> $cols */
    private function planTransform(array $cols, array $t, string $path, Errors $errors): array
    {
        return $t === [] ? $cols : $this->transforms->plan($cols, $t, $path, $errors);
    }

    /** @param list<Column> $cols */
    private function checkInlineRows(array $rows, array $cols, string $path, Errors $errors): void
    {
        $byKey = [];
        foreach ($cols as $c) {
            $byKey[$c->key] = $c;
        }
        foreach ($rows as $i => $row) {
            if (! is_array($row)) {
                continue;
            }
            foreach ($row as $k => $v) {
                $p = "{$path}[{$i}].{$k}";
                if (! isset($byKey[$k])) {
                    $errors->add($p, 'unknown_column', "column \"{$k}\" is not declared in inline.columns");

                    continue;
                }
                if ($v === null) {
                    continue;
                }
                if (is_array($v)) {
                    $errors->add($p, 'type', 'cells must be scalars');
                } elseif ($byKey[$k]->isNumeric() && ! is_numeric($v)) {
                    $errors->add($p, 'type', "must be numeric for {$byKey[$k]->type} column");
                } elseif (is_string($v) && mb_strlen($v) > 1000) {
                    $errors->add($p, 'max_length', 'cell text is too long (max 1000)');
                }
            }
            if ($errors->count() > 40) {
                return;
            }
        }
    }

    protected function walkLayout(array $node, string $path, int $depth, array &$ids, int &$count, int &$maxDepth,
        array &$types, array $bindingColumns, array $def, Errors $errors): void
    {
        $maxDepth = max($maxDepth, $depth);
        if ($depth > (int) config('genui.limits.max_depth', 6)) {
            $errors->add($path, 'too_deep', 'layout is nested too deeply', 'Flatten sections; use a grid with spans instead of nested stacks.');

            return;
        }
        $type = $node['type'] ?? null;
        if (isset($node['id'])) {
            if (isset($ids[$node['id']])) {
                $errors->add("{$path}.id", 'duplicate_id', "id \"{$node['id']}\" is used more than once");
            }
            $ids[$node['id']] = $path;
        }

        if (in_array($type, Schemas::CONTAINERS, true)) {
            foreach ($node['children'] ?? [] as $i => $child) {
                if (is_array($child)) {
                    $this->walkLayout($child, "{$path}.children[{$i}]", $depth + 1, $ids, $count, $maxDepth, $types, $bindingColumns, $def, $errors);
                }
            }
            foreach ($node['tabs'] ?? [] as $t => $tab) {
                foreach ($tab['children'] ?? [] as $i => $child) {
                    if (is_array($child)) {
                        $this->walkLayout($child, "{$path}.tabs[{$t}].children[{$i}]", $depth + 1, $ids, $count, $maxDepth, $types, $bindingColumns, $def, $errors);
                    }
                }
            }
            if ($type === 'tabs' && empty($node['tabs'])) {
                $errors->add("{$path}.tabs", 'required', 'a tabs container needs at least one tab');
            }

            return;
        }

        $count++;
        $types[] = (string) $type;
        $this->validateComponent($node, $path, 'report', $bindingColumns, $def, $errors);
    }

    /** @param array<string, list<Column>> $bindingColumns */
    public function validateComponent(array $node, string $path, string $context, array $bindingColumns, array $def, Errors $errors): void
    {
        $type = (string) ($node['type'] ?? '');
        $spec = $this->components->get($type);
        if ($spec === null) {
            $errors->add("{$path}.type", 'unknown_component', "component type \"{$type}\" is not registered",
                self::nearest($type, $this->components->types($context)) ?? 'Call the component catalog tool.');

            return;
        }
        if (! $spec->supports($context)) {
            $errors->add("{$path}.type", 'wrong_context', "\"{$type}\" cannot be used in a {$context}");

            return;
        }

        $props = $node['props'] ?? [];
        $spec->props->validate($props, "{$path}.props", $errors);

        $ref = $node['data_ref'] ?? null;
        if ($spec->binding === 'required' && $ref === null) {
            $errors->add("{$path}.data_ref", 'required', "\"{$type}\" needs data: set data_ref to a binding id",
                'Add a binding under "data" (dataset or inline) and reference it here.');
        }
        if ($ref !== null) {
            if (! array_key_exists($ref, $def['data'] ?? [])) {
                $errors->add("{$path}.data_ref", 'unknown_binding', "binding \"{$ref}\" is not defined in data");
            } elseif ($spec->binding === 'none') {
                $errors->warn("{$path}.data_ref", 'unused_binding', "\"{$type}\" does not read data; data_ref is ignored");
            }
        }

        if (is_array($props) && $ref !== null && isset($bindingColumns[$ref])) {
            $this->checkColumns($spec->props, $props, "{$path}.props", $ref, $bindingColumns, $errors, $spec);
        } elseif (is_array($props)) {
            // Nested bindings (e.g. kpi sparkline) can still be checked without a main ref.
            $this->checkColumns($spec->props, $props, "{$path}.props", null, $bindingColumns, $errors, $spec);
        }

        $drill = $node['interactions']['drill'] ?? null;
        if (is_array($drill) && isset($drill['binding'])) {
            if (! isset($def['data'][$drill['binding']])) {
                $errors->add("{$path}.interactions.drill.binding", 'unknown_binding', "binding \"{$drill['binding']}\" is not defined");
            } elseif (isset($def['data'][$drill['binding']]['dataset'])) {
                $ds = $this->datasets->get($def['data'][$drill['binding']]['dataset']);
                if ($ds && ! array_key_exists($drill['param'], $ds->params()->properties())) {
                    $errors->add("{$path}.interactions.drill.param", 'unknown_param', "dataset \"{$ds->key()}\" has no parameter \"{$drill['param']}\"",
                        'Parameters: '.implode(', ', array_keys($ds->params()->properties())));
                }
            }
        }
    }

    /**
     * Walk the props schema and the props value together, checking every
     * ColumnNode value against the columns of the binding in scope.
     */
    private function checkColumns(Node $schema, mixed $value, string $path, ?string $ref, array $bindingColumns, Errors $errors, ComponentSpec $spec, ?string $propName = null): void
    {
        if ($schema instanceof ColumnNode) {
            if (! is_string($value) || $ref === null || ! isset($bindingColumns[$ref])) {
                return;
            }
            $col = null;
            foreach ($bindingColumns[$ref] as $c) {
                if ($c->key === $value) {
                    $col = $c;
                }
            }
            if ($col === null) {
                $errors->add($path, 'unknown_column', "column \"{$value}\" is not in binding \"{$ref}\"",
                    'Columns: '.implode(', ', array_map(fn (Column $c) => $c->key, $bindingColumns[$ref])));
            } elseif ($spec->columnTypes !== [] && in_array($propName, self::NUMERIC_ROLES, true) && ! $col->isNumeric()) {
                $errors->add($path, 'column_type', "column \"{$value}\" is {$col->type}; \"{$propName}\" needs a numeric column");
            }

            return;
        }
        if ($schema instanceof ObjectNode && is_array($value) && ! array_is_list($value)) {
            $scope = $ref;
            if (isset($value['binding']) && is_string($value['binding'])) {
                $scope = $value['binding'];
                if (! isset($bindingColumns[$scope])) {
                    $errors->add("{$path}.binding", 'unknown_binding', "binding \"{$scope}\" is not defined");

                    return;
                }
            }
            foreach ($schema->properties() as $key => $child) {
                if (array_key_exists($key, $value)) {
                    $this->checkColumns($child, $value[$key], "{$path}.{$key}", $scope, $bindingColumns, $errors, $spec, $key);
                }
            }

            return;
        }
        if ($schema instanceof ArrayNode && is_array($value) && array_is_list($value)) {
            foreach ($value as $i => $item) {
                // series[].key is a value role even though the prop is named "key".
                $role = $propName === 'series' ? 'value' : $propName;
                $this->checkColumns($schema->items(), $item, "{$path}[{$i}]", $ref, $bindingColumns, $errors, $spec, $role);
            }
        }
        if ($schema instanceof UnionNode) {
            return;
        }
    }

    private function validateFilters(array $def, array $bindingColumns, Errors $errors): void
    {
        foreach ($def['filters'] ?? [] as $i => $f) {
            foreach ($f['targets'] ?? [] as $j => $target) {
                $b = $def['data'][$target] ?? null;
                if ($b === null) {
                    $errors->add("filters[{$i}].targets[{$j}]", 'unknown_binding', "binding \"{$target}\" is not defined");

                    continue;
                }
                if (! isset($b['dataset'])) {
                    $errors->add("filters[{$i}].targets[{$j}]", 'not_filterable', 'only dataset bindings can be filtered');

                    continue;
                }
                $ds = $this->datasets->get($b['dataset']);
                if ($ds === null) {
                    continue;
                }
                $params = array_keys($ds->params()->properties());
                foreach (explode(',', (string) ($f['param'] ?? '')) as $p) {
                    $p = trim($p);
                    if ($p !== '' && ! in_array($p, $params, true)) {
                        $errors->add("filters[{$i}].param", 'unknown_param', "dataset \"{$ds->key()}\" has no parameter \"{$p}\"",
                            'Parameters: '.implode(', ', $params));
                    }
                }
                if (($f['type'] ?? null) === 'date_range' && count(explode(',', (string) ($f['param'] ?? ''))) !== 2) {
                    $errors->add("filters[{$i}].param", 'format', 'date_range filters need "from_param,to_param"');
                }
            }
        }
    }

    private function validateRefs(array $def, array $ids, Errors $errors): void
    {
        $focus = $def['presentation']['initial_focus'] ?? null;
        if ($focus !== null && ! isset($ids[$focus])) {
            $errors->add('presentation.initial_focus', 'unknown_id', "no component has id \"{$focus}\"");
        }
        foreach ($def['print']['appendix'] ?? [] as $i => $id) {
            if (! isset($ids[$id])) {
                $errors->add("print.appendix[{$i}]", 'unknown_id', "no component has id \"{$id}\"");
            }
        }
    }

    private function designWarnings(array $types, int $count, Errors $errors): void
    {
        $counts = array_count_values($types);
        foreach ($counts as $type => $n) {
            if ($n >= 6 && str_ends_with($type, '_chart')) {
                $errors->warn('layout', 'repetitive', "{$n} × {$type}: consider small_multiples or varying the visual form");
            }
        }
        if ($count > 12 && ! in_array('executive_summary', $types, true) && ! in_array('heading', $types, true)) {
            $errors->warn('layout', 'no_hierarchy', 'a long report without heading/executive_summary reads as a flat list');
        }
    }

    /** True when $user may still read every dataset the bindings use. */
    public function bindingsAuthorized(array $data, User $user): bool
    {
        foreach ($data as $b) {
            if (isset($b['dataset'])) {
                $ds = $this->datasets->get($b['dataset']);
                if ($ds === null || ! $ds->authorize($user)) {
                    return false;
                }
            }
        }

        return true;
    }

    public static function nearest(string $needle, array $haystack): ?string
    {
        $best = null;
        $bd = PHP_INT_MAX;
        foreach ($haystack as $h) {
            $d = levenshtein($needle, (string) $h);
            if ($d < $bd) {
                $bd = $d;
                $best = $h;
            }
        }

        return $best !== null && $bd <= max(3, (int) (strlen($needle) / 3)) ? "Did you mean \"{$best}\"?" : null;
    }
}
