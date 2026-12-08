<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Assets\AssetSource;
use App\Models\BuildingImage;
use App\Models\User;
use App\Services\BuildingImageThumbnailer;
use Illuminate\Support\Facades\Storage;

/** "building-image:<id>" — building photos, visible to anyone with portfolio access. */
class BuildingImageAssets implements AssetSource
{
    public function prefix(): string
    {
        return 'building-image';
    }

    public function locate(int $id, User $user, bool $thumbnail = false): ?array
    {
        if (! $user->canAccessPortfolio()) {
            return null;
        }
        $image = BuildingImage::with('building')->find($id);
        if ($image === null || $image->building === null) {
            return null;
        }
        $path = $image->path;
        if ($thumbnail) {
            $thumb = BuildingImageThumbnailer::thumbPath($image->path);
            if (Storage::disk('public')->exists($thumb)) {
                $path = $thumb;
            }
        }

        return ['disk' => 'public', 'path' => $path, 'mime' => '', 'name' => ($image->building->property_name ?? 'Building').' photo'];
    }
}
