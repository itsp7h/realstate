<?php

namespace App\Mcp\Tools\GenUI;

use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\GenUI\Document;
use App\Models\User;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('genui_library')]
#[Description(<<<'TXT'
The user's saved reports and decks.
list {query?, kind?, favorite?} · get {document_id, version?, include_data?} (definition, plus resolved data when include_data — use this to build a deck from an existing report) · save {document_id, title?, description?, tags?, favorite?, mode?: live|snapshot} · duplicate {document_id, title?} · history {document_id} · restore {document_id, version} · delete {document_id}.
TXT)]
class LibraryTool extends GenUITool
{
    protected function input(): ObjectNode
    {
        return S::obj([
            'action' => S::enum(['list', 'get', 'save', 'duplicate', 'history', 'restore', 'delete']),
            'document_id' => S::str(26),
            'version' => S::int(1),
            'include_data' => S::bool(),
            'query' => S::str(80),
            'kind' => S::enum(['report', 'deck']),
            'favorite' => S::bool(),
            'title' => S::str(160),
            'description' => S::str(1000),
            'tags' => S::arr(S::str(40), 12),
            'mode' => S::enum(['live', 'snapshot']),
            'limit' => S::int(1, 50),
        ], ['action']);
    }

    protected function run(array $args, User $user): array
    {
        $action = $args['action'];
        if ($action === 'list') {
            $q = Document::ownedBy($user)->where('status', '!=', 'archived')->latest('updated_at');
            if (isset($args['kind'])) {
                $q->where('kind', $args['kind']);
            }
            if (! empty($args['favorite'])) {
                $q->where('is_favorite', true);
            }
            if (! empty($args['query'])) {
                $q->where('title', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $args['query']).'%');
            }

            return ['documents' => $q->limit($args['limit'] ?? 20)->get()->map(fn ($d) => $this->docs()->summary($d))->all()];
        }

        if (empty($args['document_id'])) {
            throw new ToolException('invalid_arguments', "{$action} needs document_id.");
        }
        $doc = $this->document($args['document_id'], $user);

        switch ($action) {
            case 'get':
                $version = $args['version'] ?? null;
                $out = ['document' => $this->docs()->summary($doc), 'version' => $version ?? $doc->current_version,
                    'definition' => $this->docs()->definition($doc, $version)];
                if (! empty($args['include_data'])) {
                    $data = (array) $this->docs()->renderPayload($doc, $user, $version)['data'];
                    // Keep the context window sane: first 30 rows per binding.
                    $out['data'] = array_map(fn ($f) => ['rows' => array_slice($f['rows'], 0, 30), 'row_count' => count($f['rows'])] + array_intersect_key($f, ['columns' => 1, 'meta' => 1]), $data);
                }

                return $out + ['document_id' => $doc->id];

            case 'save':
                $doc->update(array_filter([
                    'title' => $args['title'] ?? null,
                    'description' => $args['description'] ?? null,
                    'tags' => $args['tags'] ?? null,
                    'is_favorite' => $args['favorite'] ?? null,
                    'mode' => $args['mode'] ?? null,
                    'status' => 'saved',
                ], fn ($v) => $v !== null));
                $snapshot = ($args['mode'] ?? null) === 'snapshot' ? $this->docs()->snapshot($doc, $user, null, 'manual')->id : null;

                return ['document_id' => $doc->id, 'document' => $this->docs()->summary($doc->fresh()), 'snapshot_id' => $snapshot];

            case 'duplicate':
                $copy = $this->docs()->duplicate($doc, $user, $args['title'] ?? null);

                return ['document_id' => $copy->id, 'document' => $this->docs()->summary($copy)];

            case 'history':
                return ['document_id' => $doc->id, 'versions' => $doc->versions()->latest('version')->limit(50)->get()
                    ->map(fn ($v) => ['version' => $v->version, 'origin' => $v->origin, 'summary' => $v->change_summary, 'at' => $v->created_at?->toAtomString()])->all()];

            case 'restore':
                if (empty($args['version'])) {
                    throw new ToolException('invalid_arguments', 'restore needs version.');
                }
                $this->docs()->restore($doc, $user, $args['version']);

                return ['document_id' => $doc->id, 'version' => $doc->fresh()->current_version];

            case 'delete':
                $doc->delete();

                return ['document_id' => $args['document_id'], 'deleted' => true];
        }

        return [];
    }
}
