<?php

namespace App\GenUI\Documents;

use App\GenUI\Components\ComponentRegistry;
use App\GenUI\Data\BindingResolver;
use App\GenUI\Definition\DefinitionValidator;
use App\GenUI\Definition\ValidationResult;
use App\GenUI\Presentation\DeckValidator;
use App\GenUI\Schema\Errors;
use App\GenUI\Settings;
use App\GenUI\Support\Audit;
use App\GenUI\Support\Branding;
use App\GenUI\Support\LiveEpochs;
use App\Models\GenUI\Document;
use App\Models\GenUI\DocumentVersion;
use App\Models\GenUI\Snapshot;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Lifecycle of GenUI documents (reports and decks): create, revise, patch,
 * render, snapshot, duplicate, restore. Every write validates the full
 * resulting definition, so a document can never hold an invalid version.
 */
class DocumentService
{
    public function __construct(
        private DefinitionValidator $reports,
        private DeckValidator $decks,
        private PatchEngine $patches,
        private BindingResolver $resolver,
        private Audit $audit,
        private Branding $branding,
        private LiveEpochs $epochs,
    ) {}

    public function validate(string $kind, mixed $definition, ?User $user): ValidationResult
    {
        $result = $kind === 'deck'
            ? $this->decks->validateDeck($definition, $user)
            : $this->reports->validateReport($definition, $user);

        // Admin switches (AI reports settings) apply to every write, not only to discovery.
        $settings = app(Settings::class);
        if ($kind === 'deck' && ! $settings->get('presentations_enabled', true)) {
            $result->errors->add('', 'presentations_disabled', 'Presentations are switched off in AI reports settings. Make a report instead, or ask an admin to switch presentations on.');
        }
        $disabled = (array) $settings->get('disabled_component_categories', []);
        if ($disabled && is_array($definition)) {
            $registry = app(ComponentRegistry::class);
            foreach (array_unique(ComponentRegistry::typesIn($definition)) as $type) {
                $category = $registry->get($type)?->category;
                if ($category !== null && in_array($category, $disabled, true)) {
                    $result->errors->add('', 'component_disabled', "\"{$type}\" ({$category}) components are switched off in AI reports settings. Use another component.");
                }
            }
        }

        return $result;
    }

    public static function kindOf(mixed $definition): string
    {
        return is_array($definition) && (($definition['kind'] ?? null) === 'deck' || isset($definition['slides'])) ? 'deck' : 'report';
    }

    /** @return array{0: Document, 1: ValidationResult} */
    public function create(User $user, array $definition, string $origin = 'mcp', ?string $client = null, ?string $summary = null): array
    {
        $max = (int) config('genui.limits.max_documents_per_user', 1000);
        if ($max > 0 && Document::where('user_id', $user->id)->count() >= $max) {
            $quota = new Errors;
            $quota->add('', 'quota', "You have {$max} reports and presentations, the most one person can keep. Delete old ones in AI reports (or ask an admin to), then try again.");
            throw new DefinitionException($quota);
        }
        $kind = self::kindOf($definition);
        $result = $this->validate($kind, $definition, $user);
        if (! $result->valid()) {
            throw new DefinitionException($result->errors);
        }
        $def = $result->definition;

        $doc = DB::transaction(function () use ($user, $def, $kind, $origin, $client, $summary) {
            $doc = Document::create([
                'kind' => $kind,
                'user_id' => $user->id,
                'title' => mb_substr($def['meta']['title'] ?? 'Untitled', 0, 160),
                'description' => isset($def['meta']['description']) ? mb_substr($def['meta']['description'], 0, 1000) : null,
                'status' => 'draft',
                'mode' => 'live',
                'current_version' => 1,
                'tags' => $def['meta']['tags'] ?? null,
                'origin' => $origin,
                'client_name' => $client ? mb_substr($client, 0, 80) : null,
            ]);
            $this->storeVersion($doc, 1, $def, $user, $origin, $summary ?? 'Created', null);

            return $doc;
        });

        $this->audit->log('document.create', $user->id, ['kind' => $kind, 'origin' => $origin, 'components' => $result->stats['components'] ?? null],
            $origin === 'mcp' ? 'mcp' : 'web', documentId: $doc->id);

        return [$doc, $result];
    }

    /** Replace the whole definition (redesign) as a new version. */
    public function revise(Document $doc, User $user, array $definition, ?int $baseVersion, string $origin = 'mcp', ?string $summary = null): ValidationResult
    {
        $definition['kind'] = $doc->kind;
        $result = $this->validate($doc->kind, $definition, $user);
        if (! $result->valid()) {
            throw new DefinitionException($result->errors);
        }
        $this->commit($doc, $user, $result->definition, $baseVersion, $origin, $summary ?? 'Revised', null);

        return $result;
    }

    /** @return array{0: ValidationResult, 1: list<string>} result and touched ids */
    public function patch(Document $doc, User $user, array $operations, ?int $baseVersion, string $origin = 'mcp', ?string $summary = null): array
    {
        $this->assertBase($doc, $baseVersion);
        $errors = new Errors;
        ['definition' => $def, 'touched' => $touched] = $this->patches->apply($this->definition($doc), $operations, $errors);
        if (! $errors->isEmpty()) {
            throw new DefinitionException($errors, 'The patch could not be applied.');
        }
        $result = $this->validate($doc->kind, $def, $user);
        if (! $result->valid()) {
            throw new DefinitionException($result->errors, 'The patched definition is invalid.');
        }
        $this->commit($doc, $user, $result->definition, $baseVersion, $origin, $summary ?? 'Patched '.implode(', ', array_slice($touched, 0, 6)), $operations);

        return [$result, $touched];
    }

    public function restore(Document $doc, User $user, int $version): void
    {
        $old = $doc->version($version) ?? throw new \InvalidArgumentException("Version {$version} does not exist.");
        $this->revise($doc, $user, $old->definition, $doc->current_version, 'web', "Restored version {$version}");
    }

    private function assertBase(Document $doc, ?int $baseVersion): void
    {
        if ($baseVersion !== null && $baseVersion !== $doc->current_version) {
            throw new VersionConflictException($doc->current_version, $baseVersion);
        }
    }

    private function commit(Document $doc, User $user, array $def, ?int $baseVersion, string $origin, string $summary, ?array $patch): void
    {
        DB::transaction(function () use ($doc, $user, $def, $baseVersion, $origin, $summary, $patch) {
            $fresh = Document::query()->lockForUpdate()->findOrFail($doc->id);
            $this->assertBase($fresh, $baseVersion);
            $next = $fresh->current_version + 1;
            $this->storeVersion($fresh, $next, $def, $user, $origin, $summary, $patch);
            $fresh->update([
                'current_version' => $next,
                'title' => mb_substr($def['meta']['title'] ?? $fresh->title, 0, 160),
            ]);
            $doc->setRawAttributes($fresh->getAttributes(), true);
            $this->pruneVersions($fresh);
        });
        $this->audit->log('document.update', $user->id, ['version' => $doc->current_version, 'summary' => $summary, 'patched' => $patch !== null],
            $origin === 'mcp' ? 'mcp' : 'web', documentId: $doc->id);
    }

    private function storeVersion(Document $doc, int $version, array $def, User $user, string $origin, ?string $summary, ?array $patch): DocumentVersion
    {
        $json = json_encode($def, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return DocumentVersion::create([
            'document_id' => $doc->id,
            'version' => $version,
            'definition' => $def,
            'definition_hash' => hash('sha256', (string) $json),
            'created_by' => $user->id,
            'origin' => $origin,
            'change_summary' => $summary ? mb_substr($summary, 0, 300) : null,
            'patch' => $patch,
        ]);
    }

    private function pruneVersions(Document $doc): void
    {
        // 0 (the default) keeps every version: a report can always be brought back as it was.
        $keep = (int) config('genui.limits.max_versions_kept', 0);
        if ($keep <= 0) {
            return;
        }
        $cut = $doc->current_version - $keep;
        if ($cut > 1) {
            // Version 1 is kept as the origin of the document.
            DocumentVersion::where('document_id', $doc->id)->where('version', '>', 1)->where('version', '<=', $cut)->delete();
        }
    }

    /** "Delete" for people and assistants: the report leaves the library but is kept, restorable. */
    public function archive(Document $doc): void
    {
        $doc->forceFill(['status' => 'archived', 'archived_at' => now()])->save();
    }

    public function unarchive(Document $doc): void
    {
        $doc->forceFill(['status' => 'saved', 'archived_at' => null])->save();
    }

    /**
     * The figures as they were the first time this version was shown, kept with
     * the report (pruning only removes export snapshots) so it can be reopened
     * exactly as it was. Taken once per version, on its first render, from the
     * very figures that render showed (no second query).
     */
    public function rememberShown(Document $doc, User $user, array $payload): ?Snapshot
    {
        $version = (int) $payload['version'];
        if ($doc->user_id !== $user->id || Snapshot::where('document_id', $doc->id)->where('version', $version)->where('reason', 'shown')->exists()) {
            return null;
        }
        $data = json_decode(json_encode($payload['data'], JSON_UNESCAPED_UNICODE), true) ?: [];

        return Snapshot::create([
            'document_id' => $doc->id,
            'version' => $version,
            'data' => $data,
            'data_hash' => hash('sha256', (string) json_encode($data, JSON_UNESCAPED_UNICODE)),
            'data_as_of' => $payload['resolved_at'] ?? now(),
            'branding' => $payload['branding'] ?? null,
            'created_by' => $user->id,
            'reason' => 'shown',
        ]);
    }

    public function definition(Document $doc, ?int $version = null): array
    {
        $v = $doc->version($version) ?? throw new \InvalidArgumentException('Version '.($version ?? $doc->current_version).' does not exist.');

        return $v->definition;
    }

    public function canView(User $user, Document $doc): bool
    {
        return $doc->user_id === $user->id;
    }

    /**
     * Everything a renderer needs: definition + data resolved for $user now.
     *
     * @param  array<string, array>  $overrides
     */
    public function renderPayload(Document $doc, User $user, ?int $version = null, array $overrides = [], ?array $only = null): array
    {
        $def = $this->definition($doc, $version);
        $data = $this->resolver->resolve($def['data'] ?? [], $user, $overrides, $only);

        return [
            'document' => $this->summary($doc),
            'version' => $version ?? $doc->current_version,
            'definition' => $def,
            'data' => (object) $data,
            'live' => $doc->mode === 'live',
            'resolved_at' => now()->toAtomString(),
            'depends_on' => $this->epochs->domainsFor($def),
            'epochs' => $this->epochs->current(),
            'branding' => $this->branding->forRender(),
        ];
    }

    /** Freeze definition + data so every page/slide of an export reads the same numbers (§17). */
    public function snapshot(Document $doc, User $user, ?int $version = null, string $reason = 'export'): Snapshot
    {
        $version ??= $doc->current_version;
        $def = $this->definition($doc, $version);
        $data = $this->resolver->resolve($def['data'] ?? [], $user, [], null, (int) config('genui.limits.max_dataset_rows', 5000));
        $json = json_encode($data, JSON_UNESCAPED_UNICODE);

        return Snapshot::create([
            'document_id' => $doc->id,
            'version' => $version,
            'data' => $data,
            'data_hash' => hash('sha256', (string) $json),
            'data_as_of' => now(),
            'branding' => $this->branding->forRender(),
            'created_by' => $user->id,
            'reason' => $reason,
        ]);
    }

    /** Open a snapshot only if the user may still read every dataset it contains. */
    public function snapshotAccessible(Snapshot $snapshot, User $user): bool
    {
        $def = $this->definition($snapshot->document, $snapshot->version);

        return $this->reports->bindingsAuthorized($def['data'] ?? [], $user);
    }

    public function duplicate(Document $doc, User $user, ?string $title = null): Document
    {
        $def = $this->definition($doc);
        $def['meta']['title'] = $title ?? mb_substr('Copy of '.$doc->title, 0, 160);
        [$copy] = $this->create($user, $def, 'web', null, 'Duplicated from '.$doc->id);
        $copy->update(['tags' => $doc->tags]);

        return $copy;
    }

    public function summary(Document $doc): array
    {
        return [
            'id' => $doc->id,
            'kind' => $doc->kind,
            'title' => $doc->title,
            'status' => $doc->status,
            'mode' => $doc->mode,
            'version' => $doc->current_version,
            'favorite' => $doc->is_favorite,
            'tags' => $doc->tags ?? [],
            'updated_at' => $doc->updated_at?->toAtomString(),
        ];
    }
}
