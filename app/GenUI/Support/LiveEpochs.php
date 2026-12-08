<?php

namespace App\GenUI\Support;

use App\GenUI\Data\DatasetRegistry;
use Illuminate\Support\Facades\Cache;

/**
 * Change counters per business table, for live reports (§17).
 *
 * Model saves/deletes bump the counter of their table. Display polls carry the
 * current counters; a live report re-fetches only the bindings whose datasets
 * depend on a table whose counter moved — no WebSocket server needed.
 */
class LiveEpochs
{
    public function __construct(private DatasetRegistry $datasets) {}

    /** @return list<string> */
    public function tracked(): array
    {
        $tables = [];
        foreach ($this->datasets->all() as $d) {
            foreach ($d->dependsOn() as $t) {
                $tables[$t] = true;
            }
        }

        return array_keys($tables);
    }

    public function bump(string $table): void
    {
        if (! in_array($table, $this->tracked(), true)) {
            return;
        }
        try {
            $key = "genui.epoch.{$table}";
            if (! Cache::has($key)) {
                Cache::forever($key, 1);
            } else {
                Cache::increment($key);
            }
        } catch (\Throwable) {
            // Live refresh is best-effort; never break a business write.
        }
    }

    /** @return array<string, int> */
    public function current(): array
    {
        $out = [];
        foreach ($this->tracked() as $t) {
            try {
                $out[$t] = (int) Cache::get("genui.epoch.{$t}", 0);
            } catch (\Throwable) {
                $out[$t] = 0;
            }
        }

        return $out;
    }

    /** Tables each binding of a definition depends on. @return array<string, list<string>> */
    public function domainsFor(array $def): array
    {
        $out = [];
        foreach ($def['data'] ?? [] as $id => $b) {
            if (isset($b['dataset']) && ($ds = $this->datasets->get($b['dataset'])) && ($b['live'] ?? true)) {
                $out[$id] = $ds->dependsOn();
            }
        }

        return $out;
    }
}
