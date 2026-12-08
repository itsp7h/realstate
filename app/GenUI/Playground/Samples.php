<?php

namespace App\GenUI\Playground;

use App\GenUI\Documents\DocumentService;

/**
 * The playground's sample definitions (§30, §70): radically different report
 * compositions, and four presentations built from the same monthly figures
 * (executive, technical, financial, educational). Files live in
 * resources/genui/samples and are validated by the test suite.
 */
class Samples
{
    public function __construct(private ?string $dir = null)
    {
        $this->dir ??= resource_path('genui/samples');
    }

    /** @return array<string, array{key:string, kind:string, title:string, description:?string, language:string, components:list<string>, datasets:list<string>}> */
    public function all(): array
    {
        $out = [];
        foreach (glob($this->dir.'/*.json') ?: [] as $file) {
            $key = basename($file, '.json');
            $def = $this->get($key);
            if ($def === null) {
                continue;
            }
            $out[$key] = [
                'key' => $key,
                'kind' => DocumentService::kindOf($def),
                'title' => (string) ($def['meta']['title'] ?? $def['title'] ?? $key),
                'description' => $def['meta']['description'] ?? null,
                'language' => (string) ($def['meta']['language'] ?? 'en'),
                'components' => array_values(array_unique(self::types($def))),
                'datasets' => array_values(array_unique(array_filter(array_map(fn ($b) => $b['dataset'] ?? null, $def['data'] ?? [])))),
            ];
        }
        // Reports first, then presentations; alphabetical within each.
        uasort($out, fn ($a, $b) => [$a['kind'] === 'deck', $a['key']] <=> [$b['kind'] === 'deck', $b['key']]);

        return $out;
    }

    public function get(string $key): ?array
    {
        if (! preg_match('/^[a-z0-9\-]{1,60}$/', $key) || ! is_file($path = "{$this->dir}/{$key}.json")) {
            return null;
        }
        $def = json_decode((string) file_get_contents($path), true);

        return is_array($def) ? $def : null;
    }

    /** @return array<string, list<string>> component type => sample keys that use it */
    public function usage(): array
    {
        $map = [];
        foreach ($this->all() as $key => $s) {
            foreach ($s['components'] as $t) {
                $map[$t][] = $key;
            }
        }

        return $map;
    }

    /** Every component type in a definition (report tree or slide elements). */
    public static function types(array $def): array
    {
        $types = [];
        $walk = function ($node) use (&$walk, &$types) {
            if (! is_array($node)) {
                return;
            }
            if (isset($node['type']) && is_string($node['type'])) {
                $types[] = $node['type'];
            }
            foreach (['children', 'components', 'tabs', 'elements', 'slides', 'layout'] as $k) {
                if (isset($node[$k]) && is_array($node[$k])) {
                    array_is_list($node[$k]) ? array_map($walk, $node[$k]) : $walk($node[$k]);
                }
            }
        };
        $walk($def);

        return array_values(array_diff($types, ['grid', 'stack', 'section', 'tabs']));
    }
}
