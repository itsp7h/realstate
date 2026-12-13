<?php

namespace App\Mcp\Tools\GenUI;

use App\GenUI\Data\TransformEngine;
use App\GenUI\Definition\Schemas;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\User;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('genui_schema')]
#[IsReadOnly]
#[Description('JSON Schema for the report definition (URD) or deck definition (UPD), whole or one part. Component props are validated separately per type — see genui_component_specs.')]
class SchemaTool extends GenUITool
{
    private const PARTS = ['full', 'meta', 'presentation', 'binding', 'transform', 'filters', 'layout_node', 'component', 'print', 'slide', 'design', 'settings', 'narration'];

    protected function input(): ObjectNode
    {
        return S::obj([
            'kind' => S::enum(['report', 'deck']),
            'part' => S::enum(self::PARTS)->describe('Default "full".'),
        ], ['kind']);
    }

    protected function run(array $args, User $user): array
    {
        $kind = $args['kind'];
        $part = $args['part'] ?? 'full';
        $root = $kind === 'deck' ? Schemas::deck() : Schemas::report();

        $schema = match ($part) {
            'full' => $root->toJsonSchema(true),
            'meta' => Schemas::meta()->toJsonSchema(false),
            'binding' => Schemas::binding()->toJsonSchema(false),
            'transform' => TransformEngine::schema()->toJsonSchema(false),
            'filters' => Schemas::filters()->toJsonSchema(false),
            'layout_node' => Schemas::container()->toJsonSchema(false),
            'component' => Schemas::component($kind === 'deck' ? 'slide' : 'report')->toJsonSchema(false),
            'slide' => Schemas::slide()->toJsonSchema(false),
            default => ($root->properties()[$part] ?? null)?->toJsonSchema(false),
        };
        if ($schema === null) {
            throw new ToolException('unknown_part', "\"{$part}\" is not part of a {$kind} definition.");
        }

        return [
            'kind' => $kind,
            'part' => $part,
            'schema_version' => Schemas::VERSION,
            'schema' => $schema,
            'notes' => $kind === 'deck'
                ? 'Slides: elements placed by frame {x,y,w,h} (0–1 of slide) on freeform slides, or area {col,row,col_span,row_span} on grid slides. Canvas is 1920 wide. Aliases: components→elements, position{x,y,width,height}→frame.'
                : 'Shorthand: "title" → meta.title; "components":[…] → a 12-column grid. Containers: section, stack, grid, tabs.',
        ];
    }
}
