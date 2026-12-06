<?php

namespace App\Http\Requests;

use App\Models\Building;
use App\Services\FloorUnitPlanner;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Adding a floor. The unit count is now a promise the app keeps — say 4 and
 * four units are created — so it is capped at something a person could have
 * meant. Validation lives here rather than in the controller because the
 * controller was validating inline, which this project does not do.
 */
class StoreFloorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // floors has unique(building_id, floor_name): without this the
            // second "Floor 3" in a building is a 500, not a field error.
            'floor_name'        => [
                'required', 'string', 'max:100',
                Rule::unique('floors')->where(
                    'building_id',
                    $this->route('building') instanceof Building ? $this->route('building')->id : null,
                ),
            ],
            'floor_code'        => ['nullable', 'string', 'max:50'],
            'block_name'        => ['nullable', 'string', 'max:100'],
            'block_code'        => ['nullable', 'string', 'max:50'],
            'total_no_of_units' => ['nullable', 'integer', 'min:1', 'max:'.FloorUnitPlanner::MAX_UNITS],
        ];
    }

    public function messages(): array
    {
        return [
            'total_no_of_units.max' => 'A floor can hold at most '.FloorUnitPlanner::MAX_UNITS
                .' units. Enter the number this floor actually has.',
            'total_no_of_units.min' => 'Enter 1 or more, or leave this blank to add the units yourself.',
            'floor_name.unique'     => 'This building already has a floor with that name. Give this one a different name.',
        ];
    }
}
