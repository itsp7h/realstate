<?php

namespace App\GenUI\Definition;

use App\GenUI\Schema\Errors;

/**
 * Turns the shorthand forms an AI is likely to write into the canonical form
 * the validator and renderers expect, and says so in warnings. Normalising is
 * deterministic: the same input always yields the same ids, so patches made
 * against a normalised definition keep pointing at the same components.
 */
class Normalizer
{
    public function report(array $def, Errors $errors): array
    {
        if (! isset($def['schema_version'])) {
            $def['schema_version'] = Schemas::VERSION;
            $errors->warn('schema_version', 'defaulted', 'assumed schema_version "'.Schemas::VERSION.'"');
        }
        $def['kind'] ??= 'report';

        if (isset($def['title']) && is_string($def['title'])) {
            $def['meta'] = is_array($def['meta'] ?? null) ? $def['meta'] : [];
            $def['meta']['title'] ??= $def['title'];
            unset($def['title']);
        }

        // The root is the implicit 12-track grid. Do not set "columns" on it: that means "children
        // without a span share the row equally", which would make every unspanned component 1/12 wide.
        if (isset($def['components'])) {
            if (isset($def['layout'])) {
                $errors->add('components', 'conflict', 'use either "layout" or the "components" shorthand, not both');
            } elseif (is_array($def['components'])) {
                $def['layout'] = ['type' => 'grid', 'id' => 'root', 'children' => $def['components']];
            }
            unset($def['components']);
        }

        if (isset($def['layout']) && is_array($def['layout'])) {
            if (array_is_list($def['layout'])) {
                $def['layout'] = ['type' => 'grid', 'id' => 'root', 'children' => $def['layout']];
            }
            $def['layout']['type'] ??= 'grid';
            $def['layout']['id'] ??= 'root';
            $counters = [];
            $assigned = 0;
            $taken = [];
            $this->collectIds($def['layout'], $taken);
            $def['layout'] = $this->assignIds($def['layout'], $counters, $assigned, $taken);
            if ($assigned > 0) {
                $errors->warn('layout', 'ids_assigned', "{$assigned} node(s) had no id and were given one",
                    'Give every component a stable id so follow-up patches can target it.');
            }
        }

        return $def;
    }

    private function collectIds(array $node, array &$taken): void
    {
        if (isset($node['id']) && is_string($node['id'])) {
            $taken[$node['id']] = true;
        }
        foreach ($node['children'] ?? [] as $c) {
            if (is_array($c)) {
                $this->collectIds($c, $taken);
            }
        }
        foreach ($node['tabs'] ?? [] as $t) {
            foreach (is_array($t) ? ($t['children'] ?? []) : [] as $c) {
                if (is_array($c)) {
                    $this->collectIds($c, $taken);
                }
            }
        }
    }

    private function assignIds(array $node, array &$counters, int &$assigned, array &$taken): array
    {
        if (! isset($node['id'])) {
            $base = is_string($node['type'] ?? null) ? preg_replace('/[^a-z0-9_]/', '', $node['type']) : 'node';
            $base = $base === '' ? 'node' : $base;
            do {
                $counters[$base] = ($counters[$base] ?? 0) + 1;
                $id = $base.'_'.$counters[$base];
            } while (isset($taken[$id]));
            $node['id'] = $id;
            $taken[$id] = true;
            $assigned++;
        }
        if (isset($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $i => $c) {
                if (is_array($c)) {
                    $node['children'][$i] = $this->assignIds($c, $counters, $assigned, $taken);
                }
            }
        }
        if (isset($node['tabs']) && is_array($node['tabs'])) {
            foreach ($node['tabs'] as $t => $tab) {
                foreach (is_array($tab) ? ($tab['children'] ?? []) : [] as $i => $c) {
                    if (is_array($c)) {
                        $node['tabs'][$t]['children'][$i] = $this->assignIds($c, $counters, $assigned, $taken);
                    }
                }
            }
        }

        return $node;
    }
}
