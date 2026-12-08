<?php

namespace App\GenUI\Assets;

use App\Models\User;
use Illuminate\Support\Facades\Storage;

/**
 * Images reach reports only through here: never remote URLs (no tracking
 * pixels, no SSRF from the PDF renderer), only files the user may see.
 */
class AssetRegistry
{
    private const MIMES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    /** @var array<string, AssetSource> */
    private array $sources = [];

    /** @param iterable<AssetSource> $sources */
    public function __construct(iterable $sources = [])
    {
        foreach ($sources as $s) {
            $this->sources[$s->prefix()] = $s;
        }
    }

    public function parse(string $ref): ?array
    {
        if (! preg_match('/^([a-z_\-]+):(\d+)$/', $ref, $m) || ! isset($this->sources[$m[1]])) {
            return null;
        }

        return [$this->sources[$m[1]], (int) $m[2]];
    }

    /** @return array{disk: string, path: string, mime: string, name: string}|null */
    public function locate(string $ref, User $user, bool $thumbnail = false): ?array
    {
        $parsed = $this->parse($ref);
        if ($parsed === null) {
            return null;
        }
        [$source, $id] = $parsed;
        $file = $source->locate($id, $user, $thumbnail);
        if ($file === null || ! Storage::disk($file['disk'])->exists($file['path'])) {
            return null;
        }
        // Trust the bytes, not the extension.
        $mime = Storage::disk($file['disk'])->mimeType($file['path']);
        if (! in_array($mime, self::MIMES, true)) {
            return null;
        }
        $file['mime'] = $mime;

        return $file;
    }

    /** Inline data URI for self-contained print/PPTX documents (size-capped). */
    public function dataUri(string $ref, User $user, int $maxBytes = 3_000_000): ?string
    {
        $file = $this->locate($ref, $user, false) ?? $this->locate($ref, $user, true);
        if ($file === null || Storage::disk($file['disk'])->size($file['path']) > $maxBytes) {
            $file = $this->locate($ref, $user, true);
        }
        if ($file === null) {
            return null;
        }

        return 'data:'.$file['mime'].';base64,'.base64_encode(Storage::disk($file['disk'])->get($file['path']));
    }
}
