<?php

namespace App\GenUI\Assets;

use App\Models\User;

/** A domain-provided source of images GenUI documents may reference ("building-image:12"). */
interface AssetSource
{
    public function prefix(): string;

    /** @return array{disk: string, path: string, mime: string, name: string}|null null when missing or not allowed */
    public function locate(int $id, User $user, bool $thumbnail = false): ?array;
}
