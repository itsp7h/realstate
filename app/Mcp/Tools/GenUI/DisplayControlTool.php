<?php

namespace App\Mcp\Tools\GenUI;

use App\GenUI\Display\DisplayService;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\GenUI\Vocabulary;
use App\Models\User;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('genui_display_control')]
#[Description(<<<'TXT'
Control a report that is open on a display, without changing its definition:
highlight / focus / clear_highlight {component_id} · set_filters {filters: {filter_id: value}} · clear_filters · view {view: live|a4} · resize {size: standard|large|full} · fullscreen · minimize · restore · theme {theme} · refresh (re-query data) · close · move {target_display} (close here, open there) · duplicate_to {target_display} · compare {compare_with: document_id} (side by side).
Returns the true delivery state.
TXT)]
class DisplayControlTool extends GenUITool
{
    private const ACTIONS = ['highlight', 'focus', 'clear_highlight', 'set_filters', 'clear_filters', 'view', 'resize', 'fullscreen',
        'minimize', 'restore', 'theme', 'refresh', 'close', 'move', 'duplicate_to', 'compare'];

    protected function input(): ObjectNode
    {
        return S::obj([
            'action' => S::enum(self::ACTIONS),
            'document_id' => S::str(26),
            'display' => S::str(64),
            'target_display' => S::str(64),
            'component_id' => S::id(),
            'filters' => S::map(S::oneOf(['scalar' => S::scalar(120), 'list' => S::arr(S::scalar(120), 20)], fn ($v) => is_array($v) ? 'list' : 'scalar'), 8),
            'view' => S::enum(['live', 'a4']),
            'size' => S::enum(Vocabulary::SIZES),
            'theme' => S::enum(Vocabulary::THEMES),
            'compare_with' => S::str(26),
            'message' => S::str(140)->describe('Optional caption shown with a highlight.'),
        ], ['action', 'document_id']);
    }

    protected function run(array $args, User $user): array
    {
        $doc = $this->document($args['document_id'], $user);
        $displays = app(DisplayService::class);
        $action = $args['action'];

        $display = isset($args['display']) ? $displays->resolveTarget($user, $args['display'], $doc) : ($displays->showing($user, $doc)[0] ?? null);
        if ($display === null) {
            return ['document_id' => $doc->id] + DisplayService::describe(null) + ['suggested_action' => 'Present it first with genui_present.'];
        }

        if (in_array($action, ['move', 'duplicate_to'], true)) {
            $target = $displays->resolveTarget($user, $args['target_display'] ?? null, $doc);
            if ($target === null || $target->id === $display->id) {
                throw new ToolException('unknown_display', 'target_display is not a different connected display of yours.',
                    ['available_displays' => array_map(fn ($d) => $d->name, $displays->online($user))]);
            }
            $opened = $displays->awaitOutcome($displays->dispatch($target, 'present', ['view' => 'live'], $doc, $doc->current_version));
            if ($action === 'move' && $opened->status === 'rendered') {
                $displays->dispatch($display, 'close', [], $doc);
            }

            return ['document_id' => $doc->id, 'action' => $action, 'from' => $display->name, 'to' => $target->name] + DisplayService::describe($opened)
                + ($action === 'move' && $opened->status !== 'rendered' ? ['note' => 'Left open on the original display because the target did not confirm.'] : []);
        }

        if ($action === 'compare') {
            $other = $this->document((string) ($args['compare_with'] ?? ''), $user);
            $event = $displays->dispatch($display, 'compare', ['with' => $other->id, 'with_version' => $other->current_version], $doc, $doc->current_version);

            return ['document_id' => $doc->id, 'compare_with' => $other->id, 'display' => $display->name] + DisplayService::describe($displays->awaitOutcome($event));
        }

        $type = match ($action) {
            'highlight', 'clear_highlight' => 'highlight',
            'focus' => 'focus',
            'set_filters', 'clear_filters' => 'filters',
            'view' => 'view',
            'resize', 'fullscreen', 'minimize', 'restore' => 'resize',
            'theme' => 'theme',
            'refresh' => 'refresh',
            'close' => 'close',
        };
        if (in_array($action, ['highlight', 'focus'], true) && empty($args['component_id'])) {
            throw new ToolException('invalid_arguments', "{$action} needs component_id.");
        }
        $payload = array_filter([
            'action' => $action,
            'component_id' => $args['component_id'] ?? null,
            'filters' => $action === 'clear_filters' ? (object) [] : ($args['filters'] ?? null),
            'view' => $args['view'] ?? null,
            'size' => match ($action) {
                'fullscreen' => 'full', 'minimize' => 'minimized', 'restore' => 'standard', default => $args['size'] ?? null
            },
            'theme' => $args['theme'] ?? null,
            'message' => $args['message'] ?? null,
        ], fn ($v) => $v !== null);

        $event = $displays->awaitOutcome($displays->dispatch($display, $type, $payload, $doc, $doc->current_version), 4);

        return ['document_id' => $doc->id, 'action' => $action, 'display' => $display->name] + DisplayService::describe($event);
    }
}
