<?php

namespace App\GenUI\Data;

use App\GenUI\Schema\Errors;
use App\Models\User;

/**
 * Turns a definition's data bindings into DataFrames for one user, now.
 *
 * Authorization is re-checked on every resolve (§27: "do not assume historical
 * authorization remains valid"). One failing binding does not sink the whole
 * report: it comes back as an empty frame carrying meta.error, so the renderer
 * can show a precise error state for that component only.
 */
class BindingResolver
{
    /** @var array<string, DataFrame> per-request memo keyed by dataset+params */
    private array $memo = [];

    public function __construct(
        private DatasetRegistry $datasets,
        private TransformEngine $transforms,
    ) {}

    /**
     * @param  array<string, array>  $bindings  definition "data" map
     * @param  array<string, array>  $overrides  binding id => param overrides (interactive filters, drill-down)
     * @param  list<string>|null  $only  resolve only these binding ids
     * @return array<string, array> binding id => DataFrame::toArray()
     */
    public function resolve(array $bindings, User $user, array $overrides = [], ?array $only = null, ?int $rowCap = null): array
    {
        $rowCap ??= (int) config('genui.limits.max_render_rows', 2000);
        $out = [];
        foreach ($bindings as $id => $binding) {
            if ($only !== null && ! in_array($id, $only, true)) {
                continue;
            }
            $out[$id] = $this->resolveOne((string) $id, $binding, $user, $overrides[$id] ?? [], $rowCap)->toArray();
        }

        return $out;
    }

    public function resolveOne(string $id, array $binding, User $user, array $override = [], ?int $rowCap = null): DataFrame
    {
        try {
            $frame = isset($binding['inline'])
                ? $this->inline($binding)
                : $this->dataset($binding, $user, $override);

            if (! empty($binding['transform'])) {
                $frame = $this->transforms->apply($frame, $binding['transform']);
            }
        } catch (BindingException $e) {
            return new DataFrame([], [], ['binding' => $id, 'error' => $e->getMessage(), 'error_code' => $e->codeName]);
        } catch (TransformException $e) {
            return new DataFrame([], [], ['binding' => $id, 'error' => 'The transform for this data is invalid.', 'error_code' => 'transform']);
        } catch (\Throwable $e) {
            report($e);

            return new DataFrame([], [], ['binding' => $id, 'error' => 'This data could not be loaded.', 'error_code' => 'internal']);
        }

        $frame->meta['binding'] = $id;
        if (isset($binding['title'])) {
            $frame->meta['title'] = $binding['title'];
        }
        if ($rowCap !== null && count($frame->rows) > $rowCap) {
            $frame->meta['total_rows'] = count($frame->rows);
            $frame->rows = array_slice($frame->rows, 0, $rowCap);
            $frame->meta['truncated'] = true;
        }

        return $frame;
    }

    private function dataset(array $binding, User $user, array $override): DataFrame
    {
        $dataset = $this->datasets->get((string) ($binding['dataset'] ?? ''));
        if ($dataset === null) {
            throw new BindingException('unknown_dataset', 'The dataset "'.($binding['dataset'] ?? '').'" no longer exists.');
        }
        if (! $dataset->authorize($user)) {
            throw new BindingException('forbidden', 'You do not have access to this data.');
        }

        $params = array_merge($binding['params'] ?? [], array_filter($override, fn ($v) => $v !== null && $v !== ''));
        $errors = new Errors;
        $params = $dataset->params()->validate($params, 'params', $errors);
        if (! $errors->isEmpty()) {
            $first = $errors->all()[0];
            throw new BindingException('invalid_params', "Invalid parameter {$first['path']}: {$first['message']}.");
        }

        $key = $dataset->key().'|'.$user->id.'|'.json_encode($params);

        return clone ($this->memo[$key] ??= $dataset->resolve($params, $user));
    }

    private function inline(array $binding): DataFrame
    {
        $cols = array_map(fn (array $c) => Column::fromArray($c + ['type' => 'string']), $binding['inline']['columns'] ?? []);
        $frame = DataFrame::make($cols, $binding['inline']['rows'] ?? []);

        return $frame->withMeta([
            'provenance' => $binding['provenance'] ?? 'ai_supplied',
            'source' => ($binding['provenance'] ?? 'ai_supplied') === 'user_supplied' ? 'Supplied by the user' : 'Supplied by the AI assistant (not verified)',
            'as_of' => now()->toAtomString(),
        ]);
    }

    public function forget(): void
    {
        $this->memo = [];
    }
}
