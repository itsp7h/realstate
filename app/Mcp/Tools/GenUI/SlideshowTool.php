<?php

namespace App\Mcp\Tools\GenUI;

use App\GenUI\Display\DisplayService;
use App\GenUI\Documents\DocumentService;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\User;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('genui_slideshow')]
#[Description(<<<'TXT'
Drive a presentation (deck) on a display, like a presenter's remote:
start {index?: 1-based slide to begin at} · next · previous · goto {index | slide_id} · end · notes (toggle the speaker-notes panel while presenting).
If the deck is not open on the display yet it is opened first. Browsers only enter true full screen after a click in the tab, so "start" fills the window instead when nobody has clicked.
Returns the true delivery state (rendered = the display confirmed it).
TXT)]
class SlideshowTool extends GenUITool
{
    private const ACTIONS = ['start', 'next', 'previous', 'goto', 'end', 'notes'];

    protected function input(): ObjectNode
    {
        return S::obj([
            'action' => S::enum(self::ACTIONS),
            'document_id' => S::str(26),
            'display' => S::str(64)->describe('Display name or id; defaults to the one already showing the deck, else your active display.'),
            'index' => S::int(1, 500)->describe('1-based slide number (start, goto).'),
            'slide_id' => S::id()->describe('Slide id (goto).'),
        ], ['action', 'document_id']);
    }

    protected function run(array $args, User $user): array
    {
        $doc = $this->document($args['document_id'], $user, 'deck');
        $displays = app(DisplayService::class);
        $action = $args['action'];

        $slides = app(DocumentService::class)->definition($doc)['slides'] ?? [];
        if ($action === 'goto') {
            if (! isset($args['index']) && ! isset($args['slide_id'])) {
                throw new ToolException('invalid_arguments', 'goto needs index or slide_id.');
            }
            $known = isset($args['slide_id'])
                ? in_array($args['slide_id'], array_column($slides, 'id'), true)
                : $args['index'] <= count($slides);
            if (! $known) {
                throw new ToolException('unknown_slide', 'That slide is not in the deck.', [
                    'slides' => array_map(fn ($s, $i) => ['index' => $i + 1, 'id' => $s['id'] ?? null, 'title' => $s['title'] ?? null], $slides, array_keys($slides)),
                ]);
            }
        }
        if ($action === 'start' && isset($args['index']) && $args['index'] > count($slides)) {
            throw new ToolException('unknown_slide', 'The deck has only '.count($slides).' slides.');
        }

        $display = isset($args['display'])
            ? $displays->resolveTarget($user, $args['display'], $doc)
            : ($displays->showing($user, $doc)[0] ?? $displays->resolveTarget($user, null, $doc));
        if ($display === null) {
            return ['document_id' => $doc->id] + DisplayService::describe(null)
                + ['suggested_action' => 'Ask the user to open the application in a browser tab, then call again.'];
        }

        $payload = array_filter([
            'action' => $action,
            'index' => $args['index'] ?? null,
            'slide_id' => $args['slide_id'] ?? null,
        ], fn ($v) => $v !== null);

        $event = $displays->awaitOutcome($displays->dispatch($display, 'slideshow', $payload, $doc, $doc->current_version), 4);

        return ['document_id' => $doc->id, 'action' => $action, 'display' => $display->name] + DisplayService::describe($event);
    }
}
