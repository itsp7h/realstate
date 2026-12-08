<?php

namespace App\Mcp\Tools\GenUI;

use App\GenUI\Data\DatasetRegistry;
use App\GenUI\Definition\DefinitionValidator;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\User;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('genui_datasets')]
#[IsReadOnly]
#[Description('The verified business datasets you are allowed to read. "list" gives keys and descriptions; "describe" gives columns (with types and units), parameters and how figures are calculated, for up to 8 datasets. Bind components to these in a definition\'s "data" section.')]
class DatasetsTool extends GenUITool
{
    protected function input(): ObjectNode
    {
        return S::obj([
            'action' => S::enum(['list', 'describe']),
            'keys' => S::arr(S::str(80), 8)->describe('For describe.'),
            'domain' => S::str(40)->describe('For list: only this domain (e.g. finance, leasing, portfolio, maintenance).'),
        ], ['action']);
    }

    protected function run(array $args, User $user): array
    {
        $registry = app(DatasetRegistry::class);
        $allowed = $registry->forUser($user, $args['domain'] ?? null);

        if ($args['action'] === 'list') {
            return [
                'datasets' => array_values(array_map(fn ($d) => ['key' => $d->key(), 'title' => $d->title(), 'domain' => $d->domain(), 'description' => $d->description()], $allowed)),
                'domains' => $registry->domains(),
            ];
        }

        $out = [];
        $missing = [];
        foreach ($args['keys'] ?? [] as $key) {
            if (isset($allowed[$key])) {
                $out[] = $allowed[$key]->describe();
            } else {
                $missing[$key] = $registry->has($key) ? 'not permitted for your role' : (DefinitionValidator::nearest($key, array_keys($allowed)) ?? 'unknown');
            }
        }

        return array_filter(['datasets' => $out, 'unavailable' => $missing ?: null]);
    }
}
