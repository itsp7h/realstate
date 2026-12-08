<?php

namespace App\Mcp\Tools\GenUI;

use App\GenUI\Display\DisplayService;
use App\GenUI\Documents\PatchEngine;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\User;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('genui_update')]
#[Description(<<<'TXT'
Modify an existing report or deck without recreating it. Prefer "operations" (incremental, by id) and fall back to a full "definition" only for a complete redesign. Every change becomes a new version; pass base_version to avoid overwriting someone else's change. Displays showing the document update in place.
Report ops: set {path,value} | unset {path} | add_component {component, parent?, before?|after?|index?} | update_component {id, changes} (deep merge; null deletes a key) | replace_component {id, component} | remove_component {id} | move_component {id, parent?, before?|after?} | set_binding {id, binding} | remove_binding {id}.
Deck ops: set | unset | set_binding | remove_binding | add_slide {slide, before?|after?|index?} | update_slide {id, changes} | replace_slide {id, slide} | remove_slide {id} | reorder_slides {order:[ids]} | duplicate_slide {id, new_id?} | add_element {slide, element} | update_element {slide, id, changes} | replace_element {slide, id, element} | remove_element {slide, id} | set_notes {slide, notes} | set_narration {slide, language, script}.
Paths: "meta.title", "print.orientation", "@<component-or-slide-id>.props.x".
TXT)]
class UpdateTool extends GenUITool
{
    protected function input(): ObjectNode
    {
        return S::obj([
            'document_id' => S::str(26),
            'base_version' => S::int(1)->describe('The version your change is based on (recommended).'),
            'operations' => S::arr(S::obj(['op' => S::enum(array_values(array_unique(array_merge(PatchEngine::REPORT_OPS, PatchEngine::DECK_OPS))))], ['op'])->allowAdditional(), 50),
            'definition' => S::obj()->allowAdditional()->describe('Full replacement definition (redesign).'),
            'summary' => S::str(200),
            'push' => S::bool()->describe('Update displays currently showing it (default true).'),
        ], ['document_id']);
    }

    protected function run(array $args, User $user): array
    {
        $doc = $this->document($args['document_id'], $user);
        if (isset($args['operations']) === isset($args['definition'])) {
            throw new ToolException('invalid_arguments', 'Give either "operations" or "definition".');
        }

        $touched = ['*'];
        if (isset($args['operations'])) {
            [$result, $touched] = $this->docs()->patch($doc, $user, $args['operations'], $args['base_version'] ?? null, 'mcp', $args['summary'] ?? null);
        } else {
            $result = $this->docs()->revise($doc, $user, $args['definition'], $args['base_version'] ?? null, 'mcp', $args['summary'] ?? null);
        }
        $doc->refresh();

        // Narration and exports made from an older version are now outdated (§66).
        $doc->exports()->where('version', '<', $doc->current_version)->where('is_stale', false)->update(['is_stale' => true]);

        $deliveries = [];
        if ($args['push'] ?? true) {
            $displays = app(DisplayService::class);
            foreach ($displays->showing($user, $doc) as $display) {
                $event = $displays->dispatch($display, 'update', ['touched' => $touched], $doc, $doc->current_version);
                $deliveries[] = ['display' => $display->name] + DisplayService::describe($displays->awaitOutcome($event, 4));
            }
        }

        return [
            'document_id' => $doc->id,
            'version' => $doc->current_version,
            'changed' => $touched,
            'warnings' => $result->errors->warnings(),
            'displays_updated' => $deliveries,
            'note' => $deliveries === [] ? 'Saved. It is not open on any display; call genui_present to show it.' : null,
        ];
    }
}
