<?php

namespace App\GenUI\Data;

use App\Models\User;

class DatasetRegistry
{
    /** @var array<string, Dataset> */
    private array $datasets = [];

    /** @param iterable<Dataset> $datasets */
    public function __construct(iterable $datasets = [])
    {
        foreach ($datasets as $d) {
            $this->register($d);
        }
    }

    public function register(Dataset $dataset): void
    {
        $this->datasets[$dataset->key()] = $dataset;
    }

    public function get(string $key): ?Dataset
    {
        return $this->datasets[$key] ?? null;
    }

    public function has(string $key): bool
    {
        return isset($this->datasets[$key]);
    }

    /** @return array<string, Dataset> */
    public function all(): array
    {
        return $this->datasets;
    }

    /** Datasets this user may read, optionally limited to one domain. @return array<string, Dataset> */
    public function forUser(User $user, ?string $domain = null): array
    {
        return array_filter($this->datasets, fn (Dataset $d) => $d->authorize($user)
            && ($domain === null || $d->domain() === $domain));
    }

    /** @return list<string> */
    public function domains(): array
    {
        return array_values(array_unique(array_map(fn (Dataset $d) => $d->domain(), $this->datasets)));
    }
}
