<?php

namespace App\GenUI\Components;

use App\GenUI\Components\Catalog\ChartComponents;
use App\GenUI\Components\Catalog\DataComponents;
use App\GenUI\Components\Catalog\InformationComponents;
use App\GenUI\Components\Catalog\MetricComponents;
use App\GenUI\Components\Catalog\SlideComponents;
use App\GenUI\Components\Catalog\StructureComponents;
use InvalidArgumentException;

/**
 * Every primitive the renderer can draw. The registry is the single source of
 * truth: the validator checks definitions against it, MCP discovery publishes
 * it, and a test asserts that each registered type has a JS renderer — so a
 * component can never be advertised without being implemented (§12).
 */
class ComponentRegistry
{
    /** @var array<string, ComponentSpec> */
    private array $specs = [];

    public function __construct()
    {
        foreach ([
            InformationComponents::specs(),
            MetricComponents::specs(),
            ChartComponents::specs(),
            StructureComponents::specs(),
            DataComponents::specs(),
            SlideComponents::specs(),
        ] as $group) {
            foreach ($group as $spec) {
                $this->register($spec);
            }
        }
    }

    public function register(ComponentSpec $spec): void
    {
        if (isset($this->specs[$spec->type])) {
            throw new InvalidArgumentException("GenUI component [{$spec->type}] is already registered.");
        }
        $this->specs[$spec->type] = $spec;
    }

    public function has(string $type): bool
    {
        return isset($this->specs[$type]);
    }

    public function get(string $type): ?ComponentSpec
    {
        return $this->specs[$type] ?? null;
    }

    /** @return array<string, ComponentSpec> */
    public function all(?string $context = null, ?string $category = null): array
    {
        return array_filter($this->specs, fn (ComponentSpec $s) => ($context === null || $s->supports($context))
            && ($category === null || $s->category === $category));
    }

    /** @return list<string> */
    public function types(?string $context = null): array
    {
        return array_keys($this->all($context));
    }

    /** @return list<string> */
    public function categories(): array
    {
        return array_values(array_unique(array_map(fn (ComponentSpec $s) => $s->category, $this->specs)));
    }

    /** Compact catalog: one line per component, grouped by category. */
    public function catalog(?string $context = null, ?string $category = null): array
    {
        $out = [];
        foreach ($this->all($context, $category) as $spec) {
            $out[$spec->category][] = $spec->summary();
        }

        return $out;
    }

    /** Every component type used in a definition (report tree or slide elements), containers excluded. @return list<string> */
    public static function typesIn(array $definition): array
    {
        $types = [];
        $walk = function ($node) use (&$walk, &$types) {
            if (! is_array($node)) {
                return;
            }
            if (isset($node['type']) && is_string($node['type'])) {
                $types[] = $node['type'];
            }
            foreach (['children', 'components', 'tabs', 'elements', 'slides', 'layout'] as $k) {
                if (isset($node[$k]) && is_array($node[$k])) {
                    array_is_list($node[$k]) ? array_map($walk, $node[$k]) : $walk($node[$k]);
                }
            }
        };
        $walk($definition);

        return array_values(array_diff($types, ['grid', 'stack', 'section', 'tabs']));
    }
}
