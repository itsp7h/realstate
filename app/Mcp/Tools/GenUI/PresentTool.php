<?php

namespace App\Mcp\Tools\GenUI;

use App\GenUI\Display\DisplayService;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\User;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('genui_present')]
#[Description(<<<'TXT'
Create a report or deck from a definition (or reopen a saved document) and open it on one of the user's connected displays. It opens in its own browser tab (presenting the same document again reloads that tab); if the browser blocks the new tab, the user gets an "Open report" button instead and diagnostics say so. The definition is validated first; on errors nothing is saved or shown and you get field-level hints.
Returns document_id + version (use them for follow-ups) and the TRUE delivery state: rendered (browser confirmed), acknowledged, delivered, accepted (display not polling yet), render_failed, or no_display. Never tell the user it is on screen unless delivery is "rendered".
For decks, view "slides" opens the studio and "player" starts the full-screen presentation (browsers may require one click to allow full screen/audio).
To show a past report exactly as the user saw it (same figures as that day), pass document_id + snapshot_id from genui_library history; without it, a saved report reopens with today's figures.
TXT)]
class PresentTool extends GenUITool
{
    protected function input(): ObjectNode
    {
        return S::obj([
            'definition' => S::obj()->allowAdditional()->describe('A report (URD) or deck (UPD) definition. Omit to present document_id.'),
            'document_id' => S::str(26),
            'version' => S::int(1),
            'snapshot_id' => S::str(26)->describe('From genui_library history (as_shown.snapshot_id): reopen that version with the figures it first showed.'),
            'display' => S::str(64)->describe('Display id or name ("Office desktop"). Default: the user\'s default/most recent display.'),
            'view' => S::enum(['live', 'a4', 'slides', 'player'])->describe('Reports: live (default) or a4 (the report set on numbered A4 pages, exactly as it prints). Decks: slides (studio, default) or player.'),
            'mode' => S::enum(['modal', 'drawer', 'fullscreen'])->describe('Override the definition\'s presentation mode.'),
            'summary' => S::str(200)->describe('One line describing this version, kept in history.'),
            'wait' => S::bool()->describe('Wait up to a few seconds for the browser to confirm rendering (default true).'),
        ]);
    }

    protected function run(array $args, User $user): array
    {
        if (isset($args['definition']) === isset($args['document_id'])) {
            throw new ToolException('invalid_arguments', 'Give either "definition" or "document_id".');
        }

        $warnings = [];
        $created = false;
        if (isset($args['definition'])) {
            [$doc, $result] = $this->docs()->create($user, $args['definition'], 'mcp', $this->clientName(), $args['summary'] ?? null);
            $warnings = $result->errors->warnings();
            $created = true;
        } else {
            $doc = $this->document($args['document_id'], $user);
        }
        $snapshot = null;
        if (! empty($args['snapshot_id'])) {
            $snapshot = \App\Models\GenUI\Snapshot::where('document_id', $doc->id)->find($args['snapshot_id']);
            if ($snapshot === null) {
                throw new ToolException('not_found', 'That saved copy of the figures does not belong to this document.', ['suggested_action' => 'Call genui_library {action:"history"} for its as_shown snapshot ids.']);
            }
            $args['version'] = $snapshot->version;
        }
        $version = $args['version'] ?? $doc->current_version;
        if ($version > $doc->current_version) {
            throw new ToolException('unknown_version', "Version {$version} does not exist (current is {$doc->current_version}).");
        }

        $displays = app(DisplayService::class);
        // A report already open in its own tab is refreshed there rather than opened again elsewhere.
        $display = isset($args['display'])
            ? $displays->resolveTarget($user, $args['display'], $doc)
            : ($displays->showing($user, $doc)[0] ?? $displays->resolveTarget($user, null, $doc));
        $base = [
            'document_id' => $doc->id,
            'kind' => $doc->kind,
            'title' => $doc->title,
            'version' => $version,
            'created' => $created,
            'warnings' => $warnings,
        ];
        if ($display === null) {
            return $base + DisplayService::describe(null) + [
                'available_displays' => array_map(fn ($d) => $d->name, $displays->online($user)),
                'suggested_action' => isset($args['display'])
                    ? 'That display is not connected. Use one of available_displays, or omit "display".'
                    : 'Ask the user to open the application in a browser, then call genui_present with this document_id.',
            ];
        }

        $view = $args['view'] ?? ($doc->isDeck() ? 'slides' : 'live');
        $event = $displays->dispatch($display, 'present', array_filter([
            'view' => $view,
            'mode' => $args['mode'] ?? null,
            'snapshot' => $snapshot?->id,
            'title' => $doc->title,
        ]), $doc, $version);
        $doc->update(['last_presented_at' => now()]);

        if ($args['wait'] ?? true) {
            $event = $displays->awaitOutcome($event);
        }

        return $base + ['display' => $display->summary(), 'view' => $view]
            + ($snapshot ? ['as_shown_on' => $snapshot->data_as_of->toAtomString()] : [])
            + DisplayService::describe($event);
    }
}
