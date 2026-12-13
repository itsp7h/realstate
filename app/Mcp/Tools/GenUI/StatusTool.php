<?php

namespace App\Mcp\Tools\GenUI;

use App\GenUI\Display\DisplayService;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\GenUI\DisplayEvent;
use App\Models\User;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('genui_status')]
#[IsReadOnly]
#[Description('Status of one document: current version and recent history, where it is displayed and the delivery state of recent display events (with any render diagnostics the browser reported), and recent exports.')]
class StatusTool extends GenUITool
{
    protected function input(): ObjectNode
    {
        return S::obj(['document_id' => S::str(26)], ['document_id']);
    }

    protected function run(array $args, User $user): array
    {
        $doc = $this->document($args['document_id'], $user);
        $events = DisplayEvent::with('display')->where('document_id', $doc->id)->latest('id')->limit(10)->get();

        return [
            'document' => $this->docs()->summary($doc),
            'history' => $doc->versions()->latest('version')->limit(10)->get(['version', 'origin', 'change_summary', 'created_at'])
                ->map(fn ($v) => ['version' => $v->version, 'origin' => $v->origin, 'summary' => $v->change_summary, 'at' => $v->created_at?->toAtomString()])->all(),
            'showing_on' => array_map(fn ($d) => $d->name, app(DisplayService::class)->showing($user, $doc)),
            'recent_display_events' => $events->map(fn (DisplayEvent $e) => [
                'display' => $e->display?->name, 'type' => $e->type, 'version' => $e->version, 'at' => $e->created_at?->toAtomString(),
            ] + DisplayService::describe($e))->all(),
            'exports' => $doc->exports()->latest()->limit(10)->get()->map->summary()->all(),
        ];
    }
}
