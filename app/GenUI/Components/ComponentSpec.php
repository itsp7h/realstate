<?php

namespace App\GenUI\Components;

use App\GenUI\Schema\ObjectNode;

/**
 * What one renderable primitive is, accepts and promises (§12: "each registered
 * component must declare…"). Everything here is published to AI clients via
 * discovery, so descriptions are written for a model reading them cold.
 */
final class ComponentSpec
{
    /**
     * @param  list<string>  $contexts  'report' and/or 'slide'
     * @param  'required'|'optional'|'none'  $binding
     * @param  array<string, string>  $dataRoles  prop name => what column it names
     * @param  list<string>  $columnTypes  accepted column types for the main value role
     * @param  array{default_span?: int, min_span?: int, min_height?: string, min_frame?: array{w: float, h: float}}  $layout
     * @param  array{behavior?: string, keep_together?: bool}  $print
     * @param  list<string>  $interactions
     */
    public function __construct(
        public readonly string $type,
        public readonly string $category,
        public readonly string $label,
        public readonly string $description,
        public readonly ObjectNode $props,
        public readonly array $contexts = ['report', 'slide'],
        public readonly string $binding = 'none',
        public readonly array $dataRoles = [],
        public readonly array $columnTypes = [],
        public readonly array $layout = [],
        public readonly array $print = [],
        public readonly array $interactions = [],
        public readonly string $a11y = '',
        public readonly ?string $useWhen = null,
        public readonly string $since = '1.0',
    ) {}

    public function supports(string $context): bool
    {
        return in_array($context, $this->contexts, true);
    }

    /** Short line for catalog listings. */
    public function summary(): array
    {
        return [
            'type' => $this->type,
            'category' => $this->category,
            'label' => $this->label,
            'description' => $this->description,
            'use_when' => $this->useWhen,
            'contexts' => $this->contexts,
            'data_binding' => $this->binding,
        ];
    }

    /** Full spec for one component, as served by get_component_specs. */
    public function detail(bool $compact = true): array
    {
        return $this->summary() + [
            'props_schema' => $this->props->toJsonSchema($compact),
            'data_roles' => (object) $this->dataRoles,
            'accepted_column_types' => $this->columnTypes,
            'layout' => (object) $this->layout,
            'print' => (object) ($this->print + ['behavior' => 'render']),
            'interactions' => $this->interactions,
            'accessibility' => $this->a11y,
            'schema_version' => $this->since,
        ];
    }
}
