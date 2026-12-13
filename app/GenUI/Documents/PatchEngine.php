<?php

namespace App\GenUI\Documents;

use App\GenUI\Schema\Errors;

/**
 * Incremental edits to a report or deck definition (§15, §66).
 *
 * Operations address nodes by their stable id ("@trend"), never by array
 * position, so a follow-up like "make the trend a bar chart" keeps working
 * after other components were added or moved. Unaffected components, filters
 * and data are untouched; the engine reports which ids it changed so the
 * caller can re-render only those and mark dependent narration stale.
 *
 * Paths for set/unset: dot segments, where a segment "@id" jumps to the node
 * with that id anywhere in the tree — "meta.title", "@trend.props.series",
 * "@opening.notes", "print.orientation".
 */
class PatchEngine
{
    public const REPORT_OPS = ['set', 'unset', 'add_component', 'update_component', 'replace_component', 'remove_component', 'move_component', 'set_binding', 'remove_binding'];

    public const DECK_OPS = ['set', 'unset', 'set_binding', 'remove_binding', 'add_slide', 'update_slide', 'replace_slide', 'remove_slide',
        'reorder_slides', 'duplicate_slide', 'add_element', 'update_element', 'replace_element', 'remove_element', 'set_notes', 'set_narration'];

    /** @var list<string> */
    private array $touched = [];

    /** @return array{definition: array, touched: list<string>} */
    public function apply(array $def, array $ops, Errors $errors): array
    {
        $this->touched = [];
        $deck = ($def['kind'] ?? 'report') === 'deck';
        $allowed = $deck ? self::DECK_OPS : self::REPORT_OPS;

        if (count($ops) > 50) {
            $errors->add('operations', 'max_items', 'at most 50 operations per patch');

            return ['definition' => $def, 'touched' => []];
        }

        foreach ($ops as $i => $op) {
            $p = "operations[{$i}]";
            if (! is_array($op) || ! is_string($op['op'] ?? null)) {
                $errors->add($p, 'type', 'each operation needs an "op"');

                continue;
            }
            if (! in_array($op['op'], $allowed, true)) {
                $errors->add("{$p}.op", 'enum', "\"{$op['op']}\" is not valid for a ".($deck ? 'deck' : 'report'), 'Allowed: '.implode(', ', $allowed));

                continue;
            }
            $before = $errors->count();
            $def = $this->{'op'.str_replace('_', '', ucwords($op['op'], '_'))}($def, $op, $p, $errors);
            if ($errors->count() > $before) {
                break; // stop at the first failing op: later ops may depend on it
            }
        }

        return ['definition' => $def, 'touched' => array_values(array_unique($this->touched))];
    }

    // ── generic ─────────────────────────────────────────────────────────

    private function opSet(array $def, array $op, string $p, Errors $errors): array
    {
        if (! array_key_exists('value', $op)) {
            $errors->add("{$p}.value", 'required', 'is required');

            return $def;
        }

        return $this->writePath($def, (string) ($op['path'] ?? ''), $op['value'], false, $p, $errors);
    }

    private function opUnset(array $def, array $op, string $p, Errors $errors): array
    {
        return $this->writePath($def, (string) ($op['path'] ?? ''), null, true, $p, $errors);
    }

    private function opSetBinding(array $def, array $op, string $p, Errors $errors): array
    {
        if (! is_string($op['id'] ?? null) || ! is_array($op['binding'] ?? null)) {
            $errors->add($p, 'required', 'set_binding needs "id" and "binding"');

            return $def;
        }
        $def['data'][$op['id']] = $op['binding'];
        $this->touched[] = 'data:'.$op['id'];

        return $def;
    }

    private function opRemoveBinding(array $def, array $op, string $p, Errors $errors): array
    {
        $id = (string) ($op['id'] ?? '');
        if (! isset($def['data'][$id])) {
            $errors->add("{$p}.id", 'unknown_binding', "binding \"{$id}\" does not exist");

            return $def;
        }
        unset($def['data'][$id]);
        $this->touched[] = 'data:'.$id;

        return $def;
    }

    // ── reports ─────────────────────────────────────────────────────────

    private function opAddComponent(array $def, array $op, string $p, Errors $errors): array
    {
        $component = $op['component'] ?? null;
        if (! is_array($component) || ! isset($component['type'])) {
            $errors->add("{$p}.component", 'required', 'add_component needs a "component" with a type');

            return $def;
        }
        if (isset($component['id']) && $this->findPath($def['layout'] ?? [], $component['id']) !== null) {
            $errors->add("{$p}.component.id", 'duplicate_id', "id \"{$component['id']}\" already exists");

            return $def;
        }
        $parent = (string) ($op['parent'] ?? ($def['layout']['id'] ?? 'root'));
        $path = $parent === ($def['layout']['id'] ?? 'root') ? [] : $this->findPath($def['layout'] ?? [], $parent);
        if ($path === null) {
            $errors->add("{$p}.parent", 'unknown_id', "no container has id \"{$parent}\"");

            return $def;
        }
        $container = $this->getAt($def['layout'], $path);
        if (! in_array($container['type'] ?? null, ['section', 'stack', 'grid', 'tabs'], true)) {
            $errors->add("{$p}.parent", 'not_container', "\"{$parent}\" is a component, not a container");

            return $def;
        }
        $children = $container['children'] ?? [];
        $index = $this->insertIndex($op, $children, $def['layout'] ?? []);
        array_splice($children, $index, 0, [$component]);
        $container['children'] = $children;
        $def['layout'] = $this->setAt($def['layout'], $path, $container);
        $this->touched[] = $component['id'] ?? $component['type'];

        return $def;
    }

    private function opUpdateComponent(array $def, array $op, string $p, Errors $errors): array
    {
        return $this->mutateNode($def, $op, $p, $errors, fn (array $node) => self::merge($node, (array) ($op['changes'] ?? [])));
    }

    private function opReplaceComponent(array $def, array $op, string $p, Errors $errors): array
    {
        if (! is_array($op['component'] ?? null)) {
            $errors->add("{$p}.component", 'required', 'is required');

            return $def;
        }

        return $this->mutateNode($def, $op, $p, $errors, fn (array $node) => $op['component'] + ['id' => $node['id']]);
    }

    private function opRemoveComponent(array $def, array $op, string $p, Errors $errors): array
    {
        $id = (string) ($op['id'] ?? '');
        $path = $this->findPath($def['layout'] ?? [], $id);
        if ($path === null || $path === []) {
            $errors->add("{$p}.id", 'unknown_id', "no component has id \"{$id}\"");

            return $def;
        }
        $def['layout'] = $this->removeAt($def['layout'], $path);
        $this->touched[] = $id;

        return $def;
    }

    private function opMoveComponent(array $def, array $op, string $p, Errors $errors): array
    {
        $id = (string) ($op['id'] ?? '');
        $path = $this->findPath($def['layout'] ?? [], $id);
        if ($path === null || $path === []) {
            $errors->add("{$p}.id", 'unknown_id', "no component has id \"{$id}\"");

            return $def;
        }
        $node = $this->getAt($def['layout'], $path);
        $def['layout'] = $this->removeAt($def['layout'], $path);

        return $this->opAddComponent($def, ['component' => $node, 'parent' => $op['parent'] ?? null, 'index' => $op['index'] ?? null,
            'before' => $op['before'] ?? null, 'after' => $op['after'] ?? null], $p, $errors);
    }

    // ── decks ───────────────────────────────────────────────────────────

    private function slideIndex(array $def, string $id): ?int
    {
        foreach ($def['slides'] ?? [] as $i => $s) {
            if (($s['id'] ?? null) === $id) {
                return $i;
            }
        }

        return null;
    }

    private function opAddSlide(array $def, array $op, string $p, Errors $errors): array
    {
        $slide = $op['slide'] ?? null;
        if (! is_array($slide)) {
            $errors->add("{$p}.slide", 'required', 'is required');

            return $def;
        }
        if (isset($slide['id']) && $this->slideIndex($def, $slide['id']) !== null) {
            $errors->add("{$p}.slide.id", 'duplicate_id', "slide \"{$slide['id']}\" already exists");

            return $def;
        }
        $slides = $def['slides'] ?? [];
        $index = $this->slideInsertIndex($def, $op, count($slides));
        array_splice($slides, $index, 0, [$slide]);
        $def['slides'] = $slides;
        $this->touched[] = $slide['id'] ?? 'slide';

        return $def;
    }

    private function slideInsertIndex(array $def, array $op, int $count): int
    {
        if (isset($op['after']) && ($i = $this->slideIndex($def, (string) $op['after'])) !== null) {
            return $i + 1;
        }
        if (isset($op['before']) && ($i = $this->slideIndex($def, (string) $op['before'])) !== null) {
            return $i;
        }

        return isset($op['index']) && is_int($op['index']) ? max(0, min($count, $op['index'])) : $count;
    }

    private function withSlide(array $def, array $op, string $p, Errors $errors, callable $fn, string $key = 'id'): array
    {
        $id = (string) ($op[$key] ?? '');
        $i = $this->slideIndex($def, $id);
        if ($i === null) {
            $errors->add("{$p}.{$key}", 'unknown_slide', "no slide has id \"{$id}\"");

            return $def;
        }
        $def['slides'][$i] = $fn($def['slides'][$i]);
        $this->touched[] = $id;

        return $def;
    }

    private function opUpdateSlide(array $def, array $op, string $p, Errors $errors): array
    {
        return $this->withSlide($def, $op, $p, $errors, fn ($s) => self::merge($s, (array) ($op['changes'] ?? [])));
    }

    private function opReplaceSlide(array $def, array $op, string $p, Errors $errors): array
    {
        if (! is_array($op['slide'] ?? null)) {
            $errors->add("{$p}.slide", 'required', 'is required');

            return $def;
        }

        return $this->withSlide($def, $op, $p, $errors, fn ($s) => ['id' => $s['id']] + $op['slide']);
    }

    private function opRemoveSlide(array $def, array $op, string $p, Errors $errors): array
    {
        $i = $this->slideIndex($def, (string) ($op['id'] ?? ''));
        if ($i === null) {
            $errors->add("{$p}.id", 'unknown_slide', 'no slide has id "'.($op['id'] ?? '').'"');

            return $def;
        }
        array_splice($def['slides'], $i, 1);
        $this->touched[] = (string) $op['id'];

        return $def;
    }

    private function opReorderSlides(array $def, array $op, string $p, Errors $errors): array
    {
        $order = $op['order'] ?? null;
        $current = array_map(fn ($s) => $s['id'] ?? null, $def['slides'] ?? []);
        if (! is_array($order) || count($order) !== count($current) || array_diff($current, $order) !== [] || count(array_unique($order)) !== count($order)) {
            $errors->add("{$p}.order", 'invalid_order', 'order must list every slide id exactly once', 'Current order: '.implode(', ', $current));

            return $def;
        }
        $byId = [];
        foreach ($def['slides'] as $s) {
            $byId[$s['id']] = $s;
        }
        $def['slides'] = array_map(fn ($id) => $byId[$id], $order);
        $this->touched[] = '*order';

        return $def;
    }

    private function opDuplicateSlide(array $def, array $op, string $p, Errors $errors): array
    {
        $i = $this->slideIndex($def, (string) ($op['id'] ?? ''));
        if ($i === null) {
            $errors->add("{$p}.id", 'unknown_slide', 'no slide has id "'.($op['id'] ?? '').'"');

            return $def;
        }
        $copy = $def['slides'][$i];
        $newId = (string) ($op['new_id'] ?? ($copy['id'].'-copy'));
        $n = 2;
        while ($this->slideIndex($def, $newId) !== null) {
            $newId = $copy['id'].'-copy-'.$n++;
        }
        $copy['id'] = $newId;
        unset($copy['narration']); // narration belongs to the original's wording
        array_splice($def['slides'], $i + 1, 0, [$copy]);
        $this->touched[] = $newId;

        return $def;
    }

    private function elementIndex(array $slide, string $id): ?int
    {
        foreach ($slide['elements'] ?? [] as $i => $e) {
            if (($e['id'] ?? null) === $id) {
                return $i;
            }
        }

        return null;
    }

    private function opAddElement(array $def, array $op, string $p, Errors $errors): array
    {
        if (! is_array($op['element'] ?? null)) {
            $errors->add("{$p}.element", 'required', 'is required');

            return $def;
        }

        return $this->withSlide($def, $op, $p, $errors, function ($s) use ($op, $p, $errors) {
            if (isset($op['element']['id']) && $this->elementIndex($s, $op['element']['id']) !== null) {
                $errors->add("{$p}.element.id", 'duplicate_id', "element \"{$op['element']['id']}\" already exists on this slide");

                return $s;
            }
            $s['elements'] ??= [];
            $s['elements'][] = $op['element'];

            return $s;
        }, 'slide');
    }

    private function opUpdateElement(array $def, array $op, string $p, Errors $errors): array
    {
        return $this->withElement($def, $op, $p, $errors, fn ($e) => self::merge($e, (array) ($op['changes'] ?? [])));
    }

    private function opReplaceElement(array $def, array $op, string $p, Errors $errors): array
    {
        return $this->withElement($def, $op, $p, $errors, fn ($e) => ['id' => $e['id']] + (array) ($op['element'] ?? []));
    }

    private function opRemoveElement(array $def, array $op, string $p, Errors $errors): array
    {
        return $this->withElement($def, $op, $p, $errors, fn ($e) => null);
    }

    private function withElement(array $def, array $op, string $p, Errors $errors, callable $fn): array
    {
        return $this->withSlide($def, $op, $p, $errors, function ($s) use ($op, $p, $errors, $fn) {
            $i = $this->elementIndex($s, (string) ($op['id'] ?? ''));
            if ($i === null) {
                $errors->add("{$p}.id", 'unknown_element', 'no element "'.($op['id'] ?? '').'" on this slide');

                return $s;
            }
            $new = $fn($s['elements'][$i]);
            if ($new === null) {
                array_splice($s['elements'], $i, 1);
            } else {
                $s['elements'][$i] = $new;
            }

            return $s;
        }, 'slide');
    }

    private function opSetNotes(array $def, array $op, string $p, Errors $errors): array
    {
        return $this->withSlide($def, $op, $p, $errors, function ($s) use ($op) {
            $s['notes'] = (string) ($op['notes'] ?? '');

            return $s;
        }, 'slide');
    }

    private function opSetNarration(array $def, array $op, string $p, Errors $errors): array
    {
        $lang = (string) ($op['language'] ?? 'en');

        return $this->withSlide($def, $op, $p, $errors, function ($s) use ($op, $lang) {
            $s['narration'][$lang] = ['script' => (string) ($op['script'] ?? '')];

            return $s;
        }, 'slide');
    }

    // ── tree helpers ────────────────────────────────────────────────────

    /**
     * Path (list of keys) from $root to the node with $id, or null.
     *
     * @return list<string|int>|null
     */
    public function findPath(array $root, string $id): ?array
    {
        if (($root['id'] ?? null) === $id) {
            return [];
        }
        foreach ($root['children'] ?? [] as $i => $child) {
            if (is_array($child) && ($sub = $this->findPath($child, $id)) !== null) {
                return array_merge(['children', $i], $sub);
            }
        }
        foreach ($root['tabs'] ?? [] as $t => $tab) {
            foreach ($tab['children'] ?? [] as $i => $child) {
                if (is_array($child) && ($sub = $this->findPath($child, $id)) !== null) {
                    return array_merge(['tabs', $t, 'children', $i], $sub);
                }
            }
        }

        return null;
    }

    private function getAt(array $root, array $path): mixed
    {
        foreach ($path as $k) {
            $root = $root[$k];
        }

        return $root;
    }

    private function setAt(array $root, array $path, mixed $value): array
    {
        if ($path === []) {
            return $value;
        }
        $k = array_shift($path);
        $root[$k] = $this->setAt($root[$k] ?? [], $path, $value);

        return $root;
    }

    private function removeAt(array $root, array $path): array
    {
        $index = array_pop($path);
        $parent = $this->getAt($root, $path);
        array_splice($parent, $index, 1);

        return $this->setAt($root, $path, $parent);
    }

    private function insertIndex(array $op, array $children, array $layout): int
    {
        foreach (['before' => 0, 'after' => 1] as $key => $offset) {
            if (isset($op[$key])) {
                foreach ($children as $i => $c) {
                    if (($c['id'] ?? null) === $op[$key]) {
                        return $i + $offset;
                    }
                }
            }
        }

        return isset($op['index']) && is_int($op['index']) ? max(0, min(count($children), $op['index'])) : count($children);
    }

    private function mutateNode(array $def, array $op, string $p, Errors $errors, callable $fn): array
    {
        $id = (string) ($op['id'] ?? '');
        $path = $this->findPath($def['layout'] ?? [], $id);
        if ($path === null) {
            $errors->add("{$p}.id", 'unknown_id', "no component has id \"{$id}\"");

            return $def;
        }
        $node = $fn($this->getAt($def['layout'], $path));
        $node['id'] = $id; // ids are stable; changing one is remove + add
        $def['layout'] = $this->setAt($def['layout'], $path, $node);
        $this->touched[] = $id;

        return $def;
    }

    /** Resolve "@id.props.x" / "meta.title" to a concrete key path. @return list<string|int>|null */
    private function resolvePath(array $def, string $path): ?array
    {
        $segments = $path === '' ? [] : explode('.', $path);
        $out = [];
        foreach ($segments as $i => $seg) {
            if (str_starts_with($seg, '@')) {
                $id = substr($seg, 1);
                if ($i !== 0) {
                    return null;
                }
                if (($def['kind'] ?? 'report') === 'deck') {
                    $si = $this->slideIndex($def, $id);
                    if ($si !== null) {
                        $out = ['slides', $si];

                        continue;
                    }
                    foreach ($def['slides'] ?? [] as $s => $slide) {
                        $ei = $this->elementIndex($slide, $id);
                        if ($ei !== null) {
                            $out = ['slides', $s, 'elements', $ei];
                            $this->touched[] = $slide['id'];

                            continue 2;
                        }
                    }

                    return null;
                }
                $found = $this->findPath($def['layout'] ?? [], $id);
                if ($found === null) {
                    return null;
                }
                $out = array_merge(['layout'], $found);
                $this->touched[] = $id;

                continue;
            }
            $out[] = ctype_digit($seg) ? (int) $seg : $seg;
        }

        return $out;
    }

    private function writePath(array $def, string $path, mixed $value, bool $unset, string $p, Errors $errors): array
    {
        $keys = $this->resolvePath($def, $path);
        if ($keys === null || $keys === []) {
            $errors->add("{$p}.path", 'invalid_path', "path \"{$path}\" does not resolve", 'Use "meta.title" or "@<component-id>.props.<prop>".');

            return $def;
        }
        if (in_array('id', $keys, true) && end($keys) === 'id') {
            $errors->add("{$p}.path", 'immutable', 'ids cannot be changed; remove and re-add instead');

            return $def;
        }
        if (in_array('kind', $keys, true) && count($keys) === 1) {
            $errors->add("{$p}.path", 'immutable', 'kind cannot be changed');

            return $def;
        }
        $this->touched[] = (string) $keys[0];
        $ref = &$def;
        $last = array_pop($keys);
        foreach ($keys as $k) {
            if (! is_array($ref)) {
                $errors->add("{$p}.path", 'invalid_path', "path \"{$path}\" crosses a non-object");

                return $def;
            }
            $ref[$k] ??= [];
            $ref = &$ref[$k];
        }
        if ($unset) {
            unset($ref[$last]);
            if (is_int($last) && is_array($ref)) {
                $ref = array_values($ref); // removing from a list keeps it a list
            }
        } else {
            $ref[$last] = $value;
        }
        unset($ref);

        return $def;
    }

    /** Deep merge: objects merge, lists and scalars replace, null deletes. */
    public static function merge(array $base, array $changes): array
    {
        foreach ($changes as $k => $v) {
            if ($v === null) {
                unset($base[$k]);
            } elseif (is_array($v) && ! array_is_list($v) && is_array($base[$k] ?? null) && ! array_is_list($base[$k])) {
                $base[$k] = self::merge($base[$k], $v);
            } else {
                $base[$k] = $v;
            }
        }

        return $base;
    }
}
