<?php

namespace App\Mcp\Tools\GenUI;

use App\GenUI\Data\BindingResolver;
use App\GenUI\Data\DatasetRegistry;
use App\GenUI\Data\TransformEngine;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\User;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('genui_query_data')]
#[IsReadOnly]
#[Description('Read verified rows from a dataset so you can analyse them before designing a report: optional parameters and a declarative transform (filter, derive, group_by, aggregate, sort, limit, select). Money is returned as exact strings in BHD. Returns at most 200 rows plus provenance (period, as-of time, calculation). Use the same dataset+params+transform as a binding to show the figures you analysed.')]
class QueryDataTool extends GenUITool
{
    protected function input(): ObjectNode
    {
        return S::obj([
            'dataset' => S::str(80),
            'params' => S::obj()->allowAdditional(),
            'transform' => TransformEngine::schema(),
            'limit' => S::int(1, 200)->describe('Rows to return (default 50).'),
        ], ['dataset']);
    }

    protected function run(array $args, User $user): array
    {
        $ds = app(DatasetRegistry::class)->get($args['dataset']);
        if ($ds === null || ! $ds->authorize($user)) {
            throw new ToolException($ds === null ? 'unknown_dataset' : 'forbidden',
                $ds === null ? "Dataset \"{$args['dataset']}\" does not exist." : 'You are not permitted to read this dataset.',
                ['suggested_action' => 'Call genui_datasets {action:"list"}.']);
        }

        $frame = app(BindingResolver::class)->resolveOne('query', ['dataset' => $args['dataset'], 'params' => $args['params'] ?? [], 'transform' => $args['transform'] ?? []], $user);
        if (isset($frame->meta['error'])) {
            throw new ToolException($frame->meta['error_code'] ?? 'query_failed', $frame->meta['error']);
        }
        $limit = $args['limit'] ?? 50;
        $total = count($frame->rows);
        $meta = $frame->meta;
        unset($meta['binding']);

        return [
            'dataset' => $args['dataset'],
            'columns' => array_map(fn ($c) => $c->toArray(), $frame->columns),
            'rows' => array_slice($frame->rows, 0, $limit),
            'returned' => min($limit, $total),
            'total_rows' => $total,
            'provenance' => $meta,
        ];
    }
}
