<?php

namespace App\Services;

use App\Models\Floor;
use App\Models\PropertyUnit;
use Illuminate\Support\Str;

/**
 * Keeps a floor's unit records in step with the number of units it declares.
 *
 * `floors.total_no_of_units` used to be a note to itself: you typed 4, the
 * floor row remembered 4, and no unit was ever created. Three screens then
 * disagreed about whether to show that 4 or the real count. It is now the
 * floor's capacity, and this class is what makes it true — it creates the
 * units a floor is short of, and names them the way the units already in this
 * database are named.
 *
 * The naming convention is read off the existing records, not invented:
 *
 *     MP1 - 23     property code, floor 2, unit 3
 *     MP3 - 111    property code, floor 11, unit 1
 *     MP3 - G1     property code, Ground Floor, unit 1
 *
 * so a floor contributes its digits where it has them and its initial where
 * it does not. Note that the convention is ambiguous above floor 9 — MP3-112
 * reads as both "floor 11, unit 2" and "floor 1, unit 12". That is how the
 * 109 units already in the database are named, so new ones match them rather
 * than being quietly correct and visibly different.
 *
 * Only the columns that identify a unit are filled in: where it is and what
 * it is called. Rent, type, condition, areas and meter numbers are left null
 * for someone to enter, because this class has no way to know them and a
 * guessed rent is worse than an empty one.
 */
class FloorUnitPlanner
{
    /**
     * A floor cannot be asked for more units than this in one go. Reaching it
     * means a typo — 400 instead of 4 — and the point is to refuse before
     * writing 400 rows, not after.
     */
    public const MAX_UNITS = 200;

    /**
     * The floor's part of a unit name: '7' for Floor 7, 'G' for Ground Floor.
     *
     * Prefers the floor code, which is already the short form ('FL7', 'GF'),
     * and falls back to the name.
     */
    public function token(Floor $floor): string
    {
        foreach ([$floor->floor_code, $floor->floor_name] as $source) {
            $source = trim((string) $source);
            if ($source === '') {
                continue;
            }

            // Digits win wherever the floor has them: FL7 → 7, Floor 11 → 11.
            if (preg_match('/\d+/', $source, $m)) {
                return ltrim($m[0], '0') ?: '0';
            }

            // No digits: the initial, which is how 'GF' and 'Ground Floor'
            // both became the 'G' in MP3 - G1.
            return Str::upper(Str::substr($source, 0, 1));
        }

        return 'U';
    }

    /** What the nth unit on this floor is called. */
    public function name(Floor $floor, int $index): string
    {
        $code = $floor->building?->property_code ?? $floor->building?->property_name ?? 'UNIT';

        return trim($code).' - '.$this->token($floor).$index;
    }

    /**
     * Create units until the floor holds $target of them, and hand back the
     * ones created. A floor already at or over $target is left alone — this
     * never deletes, because choosing what to delete is the user's.
     *
     * @return list<PropertyUnit>
     */
    public function fill(Floor $floor, int $target): array
    {
        $existing = $floor->units()->count();
        $missing  = $target - $existing;

        if ($missing < 1) {
            return [];
        }

        $building = $floor->building;

        /* Names are compared across the whole building, not just this floor:
           the convention puts the floor in the name, so a clash means the
           name is genuinely taken and the index has to move on. */
        $taken = PropertyUnit::query()
            ->where('building_id', $floor->building_id)
            ->pluck('unit_name')
            ->map(fn ($n) => Str::lower(trim((string) $n)))
            ->flip();

        $created = [];
        $index   = 0;
        /* Every name from 1..missing could be taken, so the search has to be
           able to run past that — but not forever. */
        $ceiling = $missing + self::MAX_UNITS;

        while (count($created) < $missing && $index < $ceiling) {
            $index++;
            $name = $this->name($floor, $index);

            if ($taken->has(Str::lower($name))) {
                continue;
            }

            $created[] = PropertyUnit::create([
                'building_id'       => $floor->building_id,
                'floor_id'          => $floor->id,
                'unit_name'         => $name,
                // Carried down from the building, which is where every unit
                // already in this database got them.
                'property_name'     => $building?->property_name,
                'property_code'     => $building?->property_code,
                'type_of_ownership' => $building?->type_of_ownership,
                'property_type'     => $building?->property_type,
                'land_lord_name'    => $building?->land_lord_name,
                'building_no'       => $building?->building_no,
                'road'              => $building?->road,
                'block'             => $building?->block,
                'area'              => $building?->area,
                'city'              => $building?->city,
            ]);

            $taken->put(Str::lower($name), true);
        }

        return $created;
    }
}
