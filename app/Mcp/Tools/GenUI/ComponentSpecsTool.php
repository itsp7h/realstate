<?php

namespace App\Mcp\Tools\GenUI;

use App\GenUI\Components\ComponentRegistry;
use App\GenUI\Definition\DefinitionValidator;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\User;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('genui_component_specs')]
#[IsReadOnly]
#[Description('Exact specifications for up to 15 component types: props JSON Schema, which props name data columns, accepted column types, layout and print behaviour, interactions. Fetch only the components you are about to use.')]
class ComponentSpecsTool extends GenUITool
{
    protected function input(): ObjectNode
    {
        return S::obj([
            'types' => S::arr(S::str(40), 15)->min(1)->describe('Component types, e.g. ["kpi_card","line_chart"].'),
        ], ['types']);
    }

    protected function run(array $args, User $user): array
    {
        $registry = app(ComponentRegistry::class);
        $specs = [];
        $unknown = [];
        foreach ($args['types'] as $type) {
            $spec = $registry->get($type);
            if ($spec === null) {
                $unknown[$type] = DefinitionValidator::nearest($type, $registry->types());
            } else {
                $specs[$type] = $spec->detail(true);
            }
        }

        return array_filter(['components' => $specs, 'unknown' => $unknown ?: null]);
    }
}
