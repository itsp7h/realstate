<?php

namespace App\Mcp\Tools\GenUI;

use App\GenUI\Documents\DefinitionException;
use App\GenUI\Documents\DocumentService;
use App\GenUI\Documents\VersionConflictException;
use App\GenUI\Schema\Errors;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Support\Audit;
use App\Models\GenUI\AccessToken;
use App\Models\GenUI\Document;
use App\Models\User;
use Illuminate\Container\Container;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Throwable;

/**
 * Base for every GenUI MCP tool.
 *
 * Input schemas come from the GenUI schema DSL (the same nodes validate the
 * arguments), results are always structured JSON with "ok", and failures
 * carry field-level errors plus suggested corrective actions (§8), so an AI
 * client can repair its call without guessing.
 */
abstract class GenUITool extends Tool
{
    abstract protected function input(): ObjectNode;

    /** @return array<string, mixed> structured result (without "ok") */
    abstract protected function run(array $args, User $user): array;

    public function toArray(): array
    {
        $out = parent::toArray();
        $schema = $this->input()->toJsonSchema(false);
        $schema['properties'] = (object) ($schema['properties'] ?? []);
        $out['inputSchema'] = $schema;

        return $out;
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $started = microtime(true);
        $user = $request->user();
        if (! $user instanceof User) {
            return $this->failure('unauthenticated', 'No authenticated user.');
        }

        $errors = new Errors;
        $args = $this->input()->validate($request->all(), '', $errors);
        if (! $errors->isEmpty()) {
            return $this->failure('invalid_arguments', 'The arguments are invalid.', ['errors' => $errors->all()]);
        }

        try {
            $result = $this->run(is_array($args) ? $args : [], $user);
            $this->audit($user, 'ok', $started, $result['document_id'] ?? ($args['document_id'] ?? null));

            return Response::structured(['ok' => true] + $result);
        } catch (DefinitionException $e) {
            $this->audit($user, 'error', $started, $args['document_id'] ?? null, ['reason' => 'invalid_definition']);

            return $this->failure('invalid_definition', $e->getMessage(), $e->toArray() + [
                'suggested_action' => 'Fix the listed paths (hints included) and call again. genui_component_specs returns exact props for a component type.',
            ]);
        } catch (VersionConflictException $e) {
            return $this->failure('version_conflict', $e->getMessage(), [
                'current_version' => $e->current,
                'suggested_action' => 'Fetch the current definition with genui_library {action:"get"} and re-apply your change on version '.$e->current.'.',
            ]);
        } catch (ToolException $e) {
            $this->audit($user, $e->codeName === 'forbidden' || $e->codeName === 'not_found' ? 'denied' : 'error', $started, $args['document_id'] ?? null, ['reason' => $e->codeName]);

            return $this->failure($e->codeName, $e->getMessage(), $e->details);
        } catch (Throwable $e) {
            report($e);
            $this->audit($user, 'error', $started, $args['document_id'] ?? null, ['reason' => 'internal', 'class' => $e::class]);

            return $this->failure('internal_error', 'The server could not complete this request. It has been logged.');
        }
    }

    protected function failure(string $code, string $message, array $details = []): ResponseFactory
    {
        return Response::make(Response::error(json_encode(['ok' => false, 'error' => $code, 'message' => $message] + $details,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)));
    }

    private function audit(User $user, string $outcome, float $started, ?string $documentId, array $details = []): void
    {
        Container::getInstance()->make(Audit::class)->log('mcp.'.$this->name(), $user->id, $details, 'mcp', $outcome,
            is_string($documentId) ? $documentId : null, null, (int) round((microtime(true) - $started) * 1000));
    }

    // ── helpers for subclasses ─────────────────────────────────────────

    protected function docs(): DocumentService
    {
        return Container::getInstance()->make(DocumentService::class);
    }

    /** Load a document the user owns, or fail with not_found (no existence leak). */
    protected function document(string $id, User $user, ?string $kind = null): Document
    {
        $doc = Document::find($id);
        if ($doc === null || ! $this->docs()->canView($user, $doc)) {
            throw new ToolException('not_found', "No document \"{$id}\" exists for you.", ['suggested_action' => 'List documents with genui_library {action:"list"}.']);
        }
        if ($kind !== null && $doc->kind !== $kind) {
            throw new ToolException('wrong_kind', "Document \"{$id}\" is a {$doc->kind}, not a {$kind}.");
        }

        return $doc;
    }

    /** The connected client: a GenUI token's name, or the OAuth client's name. */
    protected function clientName(): ?string
    {
        $token = request()?->attributes->get('genui_token');
        if ($token instanceof AccessToken) {
            return $token->name;
        }
        $name = request()?->attributes->get('genui_client_name');

        return is_string($name) && $name !== '' ? $name : null;
    }
}
