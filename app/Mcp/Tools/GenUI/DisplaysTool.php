<?php

namespace App\Mcp\Tools\GenUI;

use App\GenUI\Display\DisplayService;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\GenUI\Display;
use App\Models\GenUI\Document;
use App\Models\User;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('genui_displays')]
#[Description('The user\'s connected displays (open application tabs) and what each is showing right now: open reports/decks, current view, active filters, focused component, current slide, and the user\'s recent interactions (clicks, drill-downs). "rename" and "set_default" manage displays. Context is only as fresh as the last poll (≈2 s).')]
class DisplaysTool extends GenUITool
{
    protected function input(): ObjectNode
    {
        return S::obj([
            'action' => S::enum(['list', 'rename', 'set_default']),
            'display' => S::str(64),
            'name' => S::str(60),
        ], ['action']);
    }

    protected function run(array $args, User $user): array
    {
        $service = app(DisplayService::class);
        if ($args['action'] !== 'list') {
            $display = $service->resolveTarget($user, $args['display'] ?? null);
            if ($display === null || $display->user_id !== $user->id) {
                throw new ToolException('unknown_display', 'No such connected display of yours.');
            }
            if ($args['action'] === 'rename') {
                if (empty($args['name'])) {
                    throw new ToolException('invalid_arguments', 'rename needs "name".');
                }
                $display->update(['name' => $args['name']]);
            } else {
                $service->makeDefault($display);
            }
        }

        $titles = [];
        $list = array_map(function (Display $d) use (&$titles) {
            $ctx = $d->context ?? [];
            $shows = [];
            foreach ($ctx['presentations'] ?? [] as $p) {
                $id = $p['document_id'] ?? null;
                $titles[$id] ??= Document::whereKey($id)->where('user_id', $d->user_id)->value('title');
                $shows[] = $p + ['title' => $titles[$id]];
            }

            return ['showing' => $shows, 'recent_interactions' => array_slice($ctx['interactions'] ?? [], -10), 'page' => $ctx['page'] ?? null] + $d->summary();
        }, $service->online($user));

        return ['displays' => $list, 'note' => $list === [] ? 'No display is connected.' : null];
    }
}
