<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBuildingRequest;
use App\Http\Requests\UpdateBuildingRequest;
use App\Http\Requests\UpdateBuildingSettingsRequest;
use App\Models\Building;
use App\Models\CustomFieldDefinition;
use App\Models\LeaseContract;
use App\Services\DashboardAnalyticsService;
use App\Services\FormConfigService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class BuildingController extends Controller
{
    public function __construct(private DashboardAnalyticsService $analytics) {}

    public function index(Request $request)
    {
        $filters = $request->only(['search', 'property_type', 'type_of_ownership']);

        $buildings = Building::withCount(['floors', 'units', 'occupiedUnits'])
            ->with('images')
            ->filter($filters)
            ->orderBy('property_code')
            ->paginate(20)
            ->withQueryString();

        $stats = [
            'total' => Building::count(),
            'residential' => Building::where('property_type', 'Residential')->count(),
            'commercial' => Building::where('property_type', 'Commercial')->count(),
            'properties' => Building::count(),
        ];

        $monthFrom = Carbon::today()->startOfMonth();
        $monthTo = Carbon::today()->endOfMonth();
        $financials = $buildings->getCollection()->mapWithKeys(
            fn (Building $b) => [$b->id => $this->analytics->buildingSnapshot($b, $monthFrom, $monthTo)]
        );

        $formFields = app(FormConfigService::class)->getFormFields('building');
        $customFieldDefs = CustomFieldDefinition::getForForm('building');

        return view('buildings.index', compact('buildings', 'stats', 'financials', 'formFields', 'customFieldDefs'));
    }

    public function create()
    {
        $building = new Building;
        $formFields = app(FormConfigService::class)->getFormFields('building');
        $customFieldDefs = CustomFieldDefinition::getForForm('building');

        return view('buildings.create', compact('building', 'formFields', 'customFieldDefs'));
    }

    public function store(StoreBuildingRequest $request)
    {
        $validated = $request->validated();
        $validated['custom_fields'] = $request->input('custom_fields', []);
        Building::create($validated);

        return redirect()->route('buildings.index')
            ->with('success', 'Building created successfully.');
    }

    public function show(Request $request, Building $building)
    {
        $building->load('images');
        $floors = $building->floors()->orderBy('floor_name')->get();

        $units = $building->units()->with(['floor', 'activeContract.tenant.invoices'])->orderBy('unit_name')->get();

        $contracts = LeaseContract::where('property_code', $building->property_code)
            ->withReplaced()
            ->with('tenant')
            ->orderByDesc('lease_start_date')
            ->get();

        // Unique tenants derived from contracts for this building
        $tenants = $contracts->pluck('tenant')->filter()->unique('id')->values();

        // Who lives here now, and who used to. A contract that is not over
        // keeps its tenant in the first group.
        $currentTenantIds = $contracts->reject(fn (LeaseContract $c) => $c->status === 'expired')->pluck('tenant_id')->filter()->unique();
        [$tenants, $formerTenants] = $tenants->partition(fn ($t) => $currentTenantIds->contains($t->id));

        $dashboard = $this->analytics->buildingDashboard($building, $units, $contracts, Carbon::today()->year);

        // ── Mobile "Floors & Units" data: server-side search/filter, per the
        // Miknas design spec (unit number or occupant name search; All/Let/
        // Vacant/Overdue chips). Computed here so the view stays presentation-only.
        $unitSearch = trim((string) $request->input('unit_search', ''));
        $unitFilter = $request->input('unit_filter', 'all');

        $unitRows = $units->map(function ($unit) {
            $contract = $unit->activeContract;
            $tenant = $contract?->tenant;
            $status = 'vacant';
            if ($contract) {
                $status = 'let';
                if ($tenant && $tenant->invoices->isNotEmpty()) {
                    $status = $tenant->invoices->contains('status', 'overdue') ? 'overdue' : 'paid';
                }
            }

            return [
                'unit' => $unit,
                'occupant' => $tenant?->name,
                'rent' => $contract?->rent_per_month,
                'status' => $status,
            ];
        });

        if ($unitSearch !== '') {
            $unitRows = $unitRows->filter(
                fn ($row) => str_contains(strtolower($row['unit']->unit_name), strtolower($unitSearch))
                    || ($row['occupant'] && str_contains(strtolower($row['occupant']), strtolower($unitSearch)))
            );
        }

        if (in_array($unitFilter, ['let', 'vacant', 'overdue'], true)) {
            $unitRows = $unitRows->filter(fn ($row) => match ($unitFilter) {
                'let' => in_array($row['status'], ['let', 'paid'], true),
                'vacant' => $row['status'] === 'vacant',
                'overdue' => $row['status'] === 'overdue',
            });
        }

        $floorGroups = $floors->map(function ($floor) use ($unitRows) {
            $rows = $unitRows->filter(fn ($row) => $row['unit']->floor_id === $floor->id)->values();

            return [
                'id' => $floor->id,
                'name' => $floor->floor_name,
                'rows' => $rows,
                'letCount' => $rows->filter(fn ($row) => in_array($row['status'], ['let', 'paid', 'overdue'], true))->count(),
            ];
        });

        // Units imported without a floor assignment still need somewhere to show up —
        // common in this dataset, where most buildings have units but zero floor records.
        $unassignedRows = $unitRows->filter(fn ($row) => $row['unit']->floor_id === null)->values();
        if ($unassignedRows->isNotEmpty()) {
            $floorGroups->push([
                'id' => 0,
                'name' => 'Unassigned Units',
                'rows' => $unassignedRows,
                'letCount' => $unassignedRows->filter(fn ($row) => in_array($row['status'], ['let', 'paid', 'overdue'], true))->count(),
            ]);
        }

        $floorGroups = $floorGroups
            ->filter(fn ($group) => ($unitSearch === '' && $unitFilter === 'all') || $group['rows']->isNotEmpty())
            ->values();

        $showAllFloorId = $request->integer('show_all_floor') ?: null;

        return view('buildings.show', compact(
            'building', 'floors', 'units', 'contracts', 'tenants', 'formerTenants', 'dashboard',
            'floorGroups', 'unitSearch', 'unitFilter', 'showAllFloorId'
        ));
    }

    public function edit(Building $building)
    {
        $formFields = app(FormConfigService::class)->getFormFields('building');
        $customFieldDefs = CustomFieldDefinition::getForForm('building');

        return view('buildings.edit', compact('building', 'formFields', 'customFieldDefs'));
    }

    public function update(UpdateBuildingRequest $request, Building $building)
    {
        $validated = $request->validated();
        $validated['custom_fields'] = $request->input('custom_fields', []);
        $building->update($validated);

        return redirect()->route('buildings.index')
            ->with('success', 'Building updated successfully.');
    }

    public function destroy(Building $building)
    {
        $building->delete();

        return redirect()->route('buildings.index')
            ->with('success', 'Building deleted.');
    }

    public function updateSettings(UpdateBuildingSettingsRequest $request, Building $building)
    {
        $data = $request->validated();
        $data['vat_rate'] = $data['vat_enabled'] ? ($data['vat_rate'] ?? 0) : 0;

        $building->update($data);

        return redirect()->route('buildings.show', ['building' => $building, 'tab' => 'settings'])
            ->with('success', 'Building settings updated.');
    }
}
