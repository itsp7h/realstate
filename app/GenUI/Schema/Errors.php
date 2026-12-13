<?php

namespace App\GenUI\Schema;

/**
 * Validation problems collected while walking a definition.
 *
 * Each entry is field-level and machine-readable (path + code) with a short
 * human message and, where we can offer one, a corrective hint — the AI client
 * uses the hint to repair its definition without a second discovery round.
 */
class Errors
{
    /** @var list<array{path: string, code: string, message: string, hint?: string}> */
    private array $items = [];

    /** @var list<array{path: string, code: string, message: string, hint?: string}> */
    private array $warnings = [];

    public function __construct(private int $max = 50) {}

    public function add(string $path, string $code, string $message, ?string $hint = null): void
    {
        if (count($this->items) >= $this->max) {
            return;
        }
        $entry = ['path' => $path === '' ? '$' : $path, 'code' => $code, 'message' => $message];
        if ($hint !== null) {
            $entry['hint'] = $hint;
        }
        $this->items[] = $entry;
    }

    public function warn(string $path, string $code, string $message, ?string $hint = null): void
    {
        if (count($this->warnings) >= $this->max) {
            return;
        }
        $entry = ['path' => $path === '' ? '$' : $path, 'code' => $code, 'message' => $message];
        if ($hint !== null) {
            $entry['hint'] = $hint;
        }
        $this->warnings[] = $entry;
    }

    public function merge(Errors $other): void
    {
        foreach ($other->all() as $e) {
            $this->add($e['path'], $e['code'], $e['message'], $e['hint'] ?? null);
        }
        foreach ($other->warnings() as $w) {
            $this->warn($w['path'], $w['code'], $w['message'], $w['hint'] ?? null);
        }
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    public function count(): int
    {
        return count($this->items);
    }

    /** @return list<array{path: string, code: string, message: string, hint?: string}> */
    public function all(): array
    {
        return $this->items;
    }

    /** @return list<array{path: string, code: string, message: string, hint?: string}> */
    public function warnings(): array
    {
        return $this->warnings;
    }

    public function has(string $code, ?string $pathPrefix = null): bool
    {
        foreach ($this->items as $e) {
            if ($e['code'] === $code && ($pathPrefix === null || str_starts_with($e['path'], $pathPrefix))) {
                return true;
            }
        }

        return false;
    }
}
