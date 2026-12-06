<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreFloorRequest;
use App\Http\Requests\UpdateFloorRequest;
use App\Models\Building;
use App\Models\Floor;
use App\Models\PropertyUnit;
use App\Services\FloorUnitPlanner;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class FloorController extends Controller
{
    public function __construct(private readonly FloorUnitPlanner $planner)
    {
    }

    public function globalIndex(Request $request)
    {
        $buildingId = $request->input('building_id');

        $floors = Floor::with('building')
            ->withCount('units')
            ->when($buildingId, fn(Builder $q) => $q->where('building_id', $buildingId))
            ->orderBy('building_id')
            ->orderBy('floor_name')
            ->paginate(25)
            ->withQueryString();

        $buildings = Building::orderBy('property_name')->get(['id', 'property_name', 'property_code']);

        $stats = [
            'total'    => Floor::count(),
            'filtered' => $floors->total(),
        ];

        return view('floors.global-index', compact('floors', 'buildings', 'stats', 'buildingId'));
    }

    public function index(Building $building)
    {
        $floors = $building->floors()
            ->orderBy('floor_name')
            ->paginate(20)
            ->withQueryString();

        $stats = [
            'total_floors' => $building->floors()->count(),
            'total_units'  => $building->floors()->sum('total_no_of_units'),
        ];

        return view('floors.index', compact('building', 'floors', 'stats'));
    }

    /**
     * One floor and the units on it. This is where a floor row goes now: it
     * used to drop straight into the edit form, which answered "what is on
     * this floor?" with a form for renaming it.
     */
    public function show(Floor $floor)
    {
        $building = $floor->building;

        $units = $floor->units()
            ->with('activeContract.tenant')
            ->orderBy('unit_name')
            ->get();

        $let = $units->filter(fn (PropertyUnit $u) => $u->activeContract !== null);

        $stats = [
            'units'     => $units->count(),
            'declared'  => $floor->total_no_of_units,
            'let'       => $let->count(),
            'vacant'    => $units->count() - $let->count(),
            'occupancy' => $units->count() > 0 ? (int) round($let->count() / $units->count() * 100) : 0,
            // What this floor bills a month when every let unit pays — the
            // vacant ones contribute nothing, so this is earned, not potential.
            'rent'      => $let->sum(fn (PropertyUnit $u) => (float) ($u->rent_per_month ?? 0)),
        ];

        return view('floors.show', compact('building', 'floor', 'units', 'stats'));
    }

    public function create(Building $building)
    {
        $floor = new Floor();
        return view('floors.create', compact('building', 'floor'));
    }

    public function store(Building $building, StoreFloorRequest $request)
    {
        $validated = $request->validated();
        $validated['building_id'] = $building->id;

        /* The count and the units it promises are one change: a floor that
           saved but whose units did not would leave the figure lying again,
           which is the whole thing this replaces. */
        $floor = DB::transaction(function () use ($building, $validated) {
            $floor = Floor::create($validated);

            if ($floor->total_no_of_units) {
                $floor->setRelation('building', $building);
                $this->planner->fill($floor, $floor->total_no_of_units);
            }

            return $floor;
        });

        $made = (int) ($floor->total_no_of_units ?? 0);

        return redirect(route('buildings.show', $building) . '?tab=floors')
            ->with('success', $made > 0
                ? "Floor added, with {$made} unit(s) created. Open each one to set its rent and type."
                : 'Floor added successfully.');
    }

    public function edit(Floor $floor)
    {
        $building = $floor->building;

        /* The edit form has to be able to show what lowering the count would
           cost, so it is given the floor's units and which of them are let. */
        $units = $floor->units()
            ->with('activeContract.tenant')
            ->orderBy('unit_name')
            ->get();

        return view('floors.edit', compact('building', 'floor', 'units'));
    }

    public function update(UpdateFloorRequest $request, Floor $floor)
    {
        $validated = $request->validated();
        $remove    = array_values(array_unique(array_map('intval', $validated['remove_unit_ids'] ?? [])));
        unset($validated['remove_unit_ids']);

        $before = $floor->units()->count();
        $target = $validated['total_no_of_units'] ?? null;

        $added = DB::transaction(function () use ($floor, $validated, $remove, $target) {
            $floor->update($validated);

            // Removals first: the request has already checked that these are
            // this floor's, that there are exactly as many as the reduction,
            // that none is let, and that the account may delete.
            if ($remove !== []) {
                PropertyUnit::whereIn('id', $remove)->where('floor_id', $floor->id)->delete();
            }

            return $target ? count($this->planner->fill($floor->fresh(), $target)) : 0;
        });

        return redirect(route('buildings.show', $floor->building) . '?tab=floors')
            ->with('success', $this->floorSavedMessage($before, $added, count($remove)));
    }

    /** What actually happened to the units, in the words the form used. */
    private function floorSavedMessage(int $before, int $added, int $removed): string
    {
        if ($added > 0) {
            return "Floor updated. {$added} unit(s) created to match the new count"
                .($before > 0 ? ", on top of the {$before} already there." : '.');
        }

        if ($removed > 0) {
            return "Floor updated. {$removed} unit(s) removed.";
        }

        return 'Floor updated successfully.';
    }

    public function destroy(Floor $floor)
    {
        if ($floor->units()->exists()) {
            return back()->with('error', 'Cannot delete floor — it still has units linked to it.');
        }

        $building = $floor->building;
        $floor->delete();

        return redirect(route('buildings.show', $building) . '?tab=floors')
            ->with('success', 'Floor deleted successfully.');
    }
}
