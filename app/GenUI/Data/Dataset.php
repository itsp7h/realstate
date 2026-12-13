<?php

namespace App\GenUI\Data;

use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\User;

/**
 * A named, permission-aware, parameterised source of verified business data.
 *
 * Datasets are the only way a GenUI document reaches business data. They wrap
 * the application's existing verified calculations (services) rather than
 * re-implementing them, declare their columns statically (so a definition can
 * be validated before anything is queried), and state which access area a user
 * needs. AI clients never send SQL — they pick a dataset and parameters.
 */
abstract class Dataset
{
    /** Stable key, "<domain>.<name>", e.g. "finance.pnl_monthly". */
    abstract public function key(): string;

    abstract public function title(): string;

    /** Written for an AI reading the catalog: what it holds and when to use it. */
    abstract public function description(): string;

    /** @return list<Column> */
    abstract public function columns(): array;

    abstract protected function fetch(array $params, User $user): DataFrame;

    public function domain(): string
    {
        return explode('.', $this->key())[0];
    }

    /**
     * Access area required: portfolio | accounting | maintenance | reports | admin | any.
     * Mirrors the area predicates on User, so GenUI can never show more than
     * the user could open in the application itself.
     */
    public function area(): string
    {
        return 'portfolio';
    }

    /** Parameters accepted (validated before fetch). */
    public function params(): ObjectNode
    {
        return S::obj();
    }

    /** Model tables whose changes make this dataset stale (live reports). */
    public function dependsOn(): array
    {
        return [];
    }

    /** Server-side explanation of how the figures are computed (provenance). */
    public function calculation(): ?string
    {
        return null;
    }

    public function sensitivity(): string
    {
        return 'internal';
    }

    /** Example parameters shown in discovery. */
    public function exampleParams(): array
    {
        return [];
    }

    public function maxRows(): int
    {
        return (int) config('genui.limits.max_dataset_rows', 5000);
    }

    public function authorize(User $user): bool
    {
        return match ($this->area()) {
            'any' => true,
            'portfolio' => $user->canAccessPortfolio(),
            'accounting' => $user->canAccessAccounting(),
            'maintenance' => $user->canAccessMaintenance(),
            'reports' => $user->canViewReports(),
            'admin' => $user->isAdmin(),
            default => false,
        };
    }

    /** Fetch with params already validated + defaults applied; stamps provenance. */
    public function resolve(array $params, User $user): DataFrame
    {
        $frame = $this->fetch($params, $user);

        $truncated = false;
        if (count($frame->rows) > $this->maxRows()) {
            $frame->rows = array_slice($frame->rows, 0, $this->maxRows());
            $truncated = true;
        }

        return $frame->withMeta([
            'dataset' => $this->key(),
            'title' => $frame->meta['title'] ?? $this->title(),
            'provenance' => 'verified',
            'source' => $frame->meta['source'] ?? $this->sourceLabel(),
            'calculation' => $frame->meta['calculation'] ?? $this->calculation(),
            'as_of' => $frame->meta['as_of'] ?? now()->toAtomString(),
            'params' => $params,
            'truncated' => $truncated || ($frame->meta['truncated'] ?? false),
        ]);
    }

    protected function sourceLabel(): string
    {
        return config('app.name', 'Application').' — '.$this->title();
    }

    public function describe(bool $withSchema = true): array
    {
        $out = [
            'key' => $this->key(),
            'title' => $this->title(),
            'domain' => $this->domain(),
            'description' => $this->description(),
            'columns' => array_map(fn (Column $c) => $c->toArray(), $this->columns()),
        ];
        if ($withSchema) {
            $out['params_schema'] = $this->params()->toJsonSchema(true);
            if ($this->exampleParams() !== []) {
                $out['example_params'] = $this->exampleParams();
            }
            if ($this->calculation() !== null) {
                $out['calculation'] = $this->calculation();
            }
        }

        return $out;
    }
}
