<?php

namespace App\Http\Requests;

use App\Models\Floor;
use App\Models\PropertyUnit;
use App\Services\FloorUnitPlanner;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Editing a floor, where the unit count can move in either direction and the
 * two directions are not symmetrical.
 *
 * Raising it is safe: the floor is short of units and they get created.
 * Lowering it destroys records, so it is not something this form does on the
 * strength of a number alone — the submitter has to name the units to remove,
 * exactly as many as the reduction, and the rules below refuse anything else.
 *
 * Three things are checked before a single row is deleted:
 *
 *   • the account may delete at all. DELETE is blocked for non-admins by
 *     RestrictDestructiveActions, which is method-based and would not see
 *     units being removed through a PUT to a floor. Without this check that
 *     middleware has a hole in it.
 *   • every id named is a unit on this floor, so one form cannot reach
 *     across into another floor's units.
 *   • none of them is currently let. PropertyUnit does not soft-delete, and
 *     lease contracts, invoices, EWA bills, maintenance jobs, expenses and
 *     revenue all point at a unit id — deleting an occupied unit orphans a
 *     live tenancy, and no unit count is worth that.
 */
class UpdateFloorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $floor = $this->route('floor');
        $floor = $floor instanceof Floor ? $floor : null;

        return [
            'floor_name'        => [
                'required', 'string', 'max:100',
                Rule::unique('floors')
                    ->where('building_id', $floor?->building_id)
                    ->ignore($floor?->id),
            ],
            'floor_code'        => ['nullable', 'string', 'max:50'],
            'block_name'        => ['nullable', 'string', 'max:100'],
            'block_code'        => ['nullable', 'string', 'max:50'],
            'total_no_of_units' => ['nullable', 'integer', 'min:1', 'max:'.FloorUnitPlanner::MAX_UNITS],
            'remove_unit_ids'   => ['array'],
            'remove_unit_ids.*' => ['integer'],
        ];
    }

    public function messages(): array
    {
        return [
            'total_no_of_units.max' => 'A floor can hold at most '.FloorUnitPlanner::MAX_UNITS
                .' units. Enter the number this floor actually has.',
            'total_no_of_units.min' => 'Enter 1 or more, or leave this blank to stop tracking a count for this floor.',
            'floor_name.unique'     => 'This building already has a floor with that name. Give this one a different name.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $floor = $this->route('floor');
                if (! $floor instanceof Floor) {
                    return;
                }

                $current = $floor->units()->count();
                $target  = $this->input('total_no_of_units');
                $target  = ($target === null || $target === '') ? null : (int) $target;
                $chosen  = array_values(array_unique(array_map('intval', (array) $this->input('remove_unit_ids', []))));

                // Nothing is being reduced, so nothing may be removed. A form
                // that ships ids without a reduction is out of step with
                // itself and must not delete on the quiet.
                if ($target === null || $target >= $current) {
                    if ($chosen !== []) {
                        $validator->errors()->add(
                            'remove_unit_ids',
                            'Units were marked for removal but the unit count is not being reduced. Reload the page and try again.',
                        );
                    }

                    return;
                }

                $surplus = $current - $target;

                if (! $this->user()?->canDelete()) {
                    $validator->errors()->add(
                        'total_no_of_units',
                        "Lowering this to {$target} would delete {$surplus} unit(s), and your role cannot delete records. "
                        ."This floor has {$current}. Ask an administrator, or leave the count at {$current}.",
                    );

                    return;
                }

                if (count($chosen) !== $surplus) {
                    $validator->errors()->add(
                        'remove_unit_ids',
                        "Select exactly {$surplus} unit(s) to remove — this floor has {$current} and you are lowering it to {$target}.",
                    );

                    return;
                }

                $units = PropertyUnit::query()
                    ->with('activeContract')
                    ->whereIn('id', $chosen)
                    ->get();

                if ($units->count() !== count($chosen)
                    || $units->contains(fn (PropertyUnit $u) => $u->floor_id !== $floor->id)) {
                    $validator->errors()->add(
                        'remove_unit_ids',
                        'One of the selected units is not on this floor. Reload the page and try again.',
                    );

                    return;
                }

                $let = $units->filter(fn (PropertyUnit $u) => $u->activeContract !== null);
                if ($let->isNotEmpty()) {
                    $validator->errors()->add(
                        'remove_unit_ids',
                        'These units are let and cannot be removed: '.$let->pluck('unit_name')->join(', ')
                        .'. End the lease first, or pick vacant units instead.',
                    );
                }
            },
        ];
    }
}
