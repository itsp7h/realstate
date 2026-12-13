<?php

namespace App\Mcp\Tools\GenUI;

use App\GenUI\Documents\DocumentService;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\User;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('genui_validate')]
#[IsReadOnly]
#[Description('Validate a report or deck definition without saving or showing it. Returns field-level errors with hints, design warnings, and stats (components, slides, bindings). genui_present validates too, so use this only for dry runs.')]
class ValidateTool extends GenUITool
{
    protected function input(): ObjectNode
    {
        return S::obj(['definition' => S::obj()->allowAdditional()], ['definition']);
    }

    protected function run(array $args, User $user): array
    {
        $def = $args['definition'];
        $kind = DocumentService::kindOf($def);

        return ['kind' => $kind] + $this->docs()->validate($kind, $def, $user)->toArray();
    }
}
