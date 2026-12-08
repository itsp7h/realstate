<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\BuildingImage;
use App\Models\User;

class PortfolioAssetsDataset extends RealEstateDataset
{
    public function key(): string
    {
        return 'portfolio.assets';
    }

    public function title(): string
    {
        return 'Building photos';
    }

    public function description(): string
    {
        return 'Building photographs as image assets. Each row has asset_id "building-image:<id>" (pass it to image/gallery/hero components), '
            .'the building it shows and a caption. Rows are in each building\'s own photo order; is_cover marks the first photo of a building.';
    }

    public function params(): ObjectNode
    {
        return S::obj([
            'building_id' => self::idParam('Only photos of this building.'),
            'cover_only' => S::bool()->nullable()->describe('Only the first (cover) photo of each building.'),
        ]);
    }

    public function columns(): array
    {
        return [
            Column::string('asset_id', 'Asset ID'),
            Column::integer('building_id', 'Building ID'),
            Column::string('building', 'Building'),
            Column::string('building_code', 'Building code'),
            Column::string('caption', 'Caption'),
            Column::integer('sort_order', 'Order'),
            Column::boolean('is_cover', 'Cover photo'),
        ];
    }

    public function dependsOn(): array
    {
        return ['building_images', 'buildings'];
    }

    public function calculation(): ?string
    {
        return 'Photos uploaded on each building\'s page, in their saved order.';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        $images = BuildingImage::query()
            ->with('building:id,property_name,property_code')
            ->whereHas('building')
            ->when($params['building_id'] ?? null, fn ($q, $v) => $q->where('building_id', $v))
            ->orderBy('building_id')->orderBy('sort_order')->orderBy('id')
            ->get();

        $seen = [];
        $rows = [];
        foreach ($images as $img) {
            $isCover = ! isset($seen[$img->building_id]);
            $seen[$img->building_id] = ($seen[$img->building_id] ?? 0) + 1;
            if (! empty($params['cover_only']) && ! $isCover) {
                continue;
            }
            $rows[] = [
                'asset_id' => 'building-image:'.$img->id,
                'building_id' => $img->building_id,
                'building' => $img->building->property_name,
                'building_code' => $img->building->property_code,
                'caption' => $img->building->property_name.' — photo '.$seen[$img->building_id],
                'sort_order' => $img->sort_order,
                'is_cover' => $isCover,
            ];
        }

        return DataFrame::make($this->columns(), $rows);
    }
}
