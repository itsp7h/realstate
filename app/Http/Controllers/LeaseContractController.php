<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLeaseContractRequest;
use App\Http\Requests\TerminateLeaseContractRequest;
use App\Http\Requests\UpdateLeaseContractRequest;
use App\Models\Building;
use App\Models\Floor;
use App\Models\LeaseContract;
use App\Models\Tenant;
use App\Models\PropertyUnit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class LeaseContractController extends Controller
{
    public function index(Request $request)
    {
        $query = LeaseContract::with('tenant');
        $today = Carbon::today();
        $asOf  = $request->input('as_of') ? Carbon::parse($request->input('as_of')) : $today;

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('lease_agreement_no', 'like', "%{$search}%")
                  ->orWhere('tenant_name', 'like', "%{$search}%")
                  ->orWhere('property_code', 'like', "%{$search}%")
                  ->orWhere('unit', 'like', "%{$search}%");
            });
        }

        if ($code = $request->input('property_code')) {
            $query->where('property_code', $code);
        }

        if ($status = $request->input('status')) {
            match ($status) {
                'active'   => $query->runningOn($asOf),
                'expiring' => $query->termEndingBetween($asOf, $asOf->copy()->addDays(30)),
                'expired'  => $query->ended($asOf),
                'upcoming' => $query->where('lease_start_date', '>', $asOf),
                'terminated' => $query->whereNotNull('terminated_on'),
                default    => null,
            };
        }

        if ($sort = $request->input('sort')) {
            $query->orderBy($sort, $request->input('direction', 'asc'));
        } else {
            $query->orderByDesc('lease_start_date');
        }

        $contracts = $query->withReplaced()->paginate(15)->withQueryString();

        $stats = [
            'total'    => LeaseContract::count(),
            'active'   => LeaseContract::runningOn($asOf)->count(),
            'expiring' => LeaseContract::termEndingBetween($asOf, $asOf->copy()->addDays(30))->count(),
            'expired'  => LeaseContract::ended($asOf)->count(),
        ];

        $propertyCodes = LeaseContract::select('property_code')
            ->whereNotNull('property_code')
            ->distinct()
            ->orderBy('property_code')
            ->pluck('property_code');

        $tenants  = Tenant::orderBy('name')->get(['id', 'name', 'tenant_type']);
        $units    = PropertyUnit::orderBy('unit_name')->get(['id', 'unit_name', 'building_id', 'floor_id']);
        $buildings = Building::orderBy('property_name')->get(['id', 'property_name', 'property_code']);
        $floors    = Floor::orderBy('floor_name')->get(['id', 'building_id', 'floor_name', 'floor_code', 'block_name', 'block_code']);

        $asOfValue = $request->input('as_of', '');

        return view('lease-contracts.index', compact('contracts', 'stats', 'propertyCodes', 'tenants', 'units', 'buildings', 'floors', 'asOfValue'));
    }

    public function create()
    {
        $tenants = Tenant::orderBy('name')->get(['id', 'name', 'tenant_type']);
        $units   = PropertyUnit::orderBy('unit_name')->get(['id', 'unit_name', 'property_code', 'floor_code']);

        return view('lease-contracts.create', compact('tenants', 'units'));
    }

    public function store(StoreLeaseContractRequest $request)
    {
        $data = $request->validated();
        $this->syncTenantName($data);

        if (empty($data['lease_agreement_no'])) {
            $data['lease_agreement_no'] = LeaseContract::generateNumber();
        }

        $contract = LeaseContract::create($data);
        $ended    = $contract->endReplaced();

        $message = 'Lease contract created successfully.';
        if ($ended->isNotEmpty()) {
            $message .= ' Ended the previous contract on this unit ('
                .$ended->map(fn ($c) => $c->lease_agreement_no ?: '#'.$c->id)->implode(', ')
                .') on '.$contract->lease_start_date->copy()->subDay()->format('d M Y').'.';
        }

        return redirect()->route('lease-contracts.index')->with('success', $message);
    }

    public function show(LeaseContract $leaseContract)
    {
        $leaseContract->load('tenant', 'propertyUnit');

        return view('lease-contracts.show', compact('leaseContract'));
    }

    public function edit(LeaseContract $leaseContract)
    {
        $tenants = Tenant::orderBy('name')->get(['id', 'name', 'tenant_type']);
        $units   = PropertyUnit::orderBy('unit_name')->get(['id', 'unit_name', 'property_code', 'floor_code']);

        return view('lease-contracts.edit', compact('leaseContract', 'tenants', 'units'));
    }

    public function update(UpdateLeaseContractRequest $request, LeaseContract $leaseContract)
    {
        $data = $request->validated();
        $this->syncTenantName($data);

        $leaseContract->update($data);

        return redirect()->route('lease-contracts.index')
            ->with('success', 'Lease contract updated successfully.');
    }

    /**
     * End a contract. Leases roll over until someone does this.
     */
    public function terminate(TerminateLeaseContractRequest $request, LeaseContract $leaseContract)
    {
        $data = $request->validated();
        $date = Carbon::parse($data['terminated_on'])->startOfDay();

        $leaseContract->terminate($date, $data['termination_reason'] ?? null);

        return redirect()->route('lease-contracts.show', $leaseContract)
            ->with('success', 'Contract terminated — it ends on '.$date->format('d M Y').' and will not renew.');
    }

    /**
     * Undo a termination. The contract gets its dates back and renews again,
     * unless a later contract has taken the unit: two would then be invoiced.
     */
    public function reinstate(LeaseContract $leaseContract)
    {
        $back = redirect()->route('lease-contracts.show', $leaseContract);

        if (! $leaseContract->isTerminated()) {
            return $back->with('error', 'This contract is not terminated.');
        }

        if ($next = $leaseContract->successor()) {
            return $back->with('error', 'The termination was not cancelled: contract '
                .($next->lease_agreement_no ?: '#'.$next->id).' ('.$next->tenant_name.') has taken over this unit from '
                .$next->lease_start_date->format('d M Y').'.');
        }

        $restored = $leaseContract->reinstate();
        $ends     = $leaseContract->current_end_date?->format('d M Y');

        return $back->with('success', $restored
            ? "Termination cancelled. The current term ends on {$ends}, then the contract renews automatically."
            : 'Termination cancelled, but the original end dates are no longer on record. Check the lease, rent and service end dates.');
    }

    public function destroy(LeaseContract $leaseContract)
    {
        $leaseContract->delete();

        return redirect()->route('lease-contracts.index')
            ->with('success', 'Lease contract deleted successfully.');
    }

    public function search(Request $request): JsonResponse
    {
        $q = trim($request->input('q', ''));

        $contracts = LeaseContract::query()
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('tenant_name', 'like', "%{$q}%")
                        ->orWhere('property_name', 'like', "%{$q}%")
                        ->orWhere('lease_agreement_no', 'like', "%{$q}%")
                        ->orWhere('unit', 'like', "%{$q}%");
                });
            })
            ->orderBy('tenant_name')
            ->limit(15)
            ->withReplaced()
            ->get();

        return response()->json($contracts->map(fn($c) => [
            'id'             => $c->id,
            'label'          => $c->tenant_name . ' — ' . $c->property_name . ($c->unit ? ' / ' . $c->unit : ''),
            'tenant_name'    => $c->tenant_name,
            'property_name'  => $c->property_name,
            'unit'           => $c->unit ?? '',
            'agreement_no'   => $c->lease_agreement_no ?? '',
            'start'          => $c->lease_start_date ? \Carbon\Carbon::parse($c->lease_start_date)->format('d M Y') : '',
            'end'            => $c->current_end_date?->format('d M Y') ?? '',
            'rent'           => $c->rent_per_month   ? number_format((float)$c->rent_per_month, 3) : '',
            'ewa_cap'        => $c->ewa_cap           ? number_format((float)$c->ewa_cap, 3) : '',
        ]));
    }

    /**
     * Active lease contracts for a given tenant, for auto-filling invoice lines.
     */
    public function activeForTenant(Tenant $tenant): JsonResponse
    {
        $contracts = LeaseContract::where('tenant_id', $tenant->id)
            ->runningOn()
            ->orderBy('property_name')
            ->get(['id', 'lease_agreement_no', 'property_name', 'property_code', 'unit', 'rent_per_month', 'vat_enabled', 'vat_rate']);

        return response()->json($contracts->map(fn ($c) => [
            'id'                 => $c->id,
            'property_name'      => $c->property_name,
            'unit'               => $c->unit ?? '',
            'lease_agreement_no' => $c->lease_agreement_no ?? '',
            'amount'             => $c->rent_per_month ? number_format((float) $c->rent_per_month, 3, '.', '') : '',
            'vat_rate'           => $c->effective_vat_rate,
        ]));
    }

    /**
     * A tenant's lease contracts, searchable by property/unit/agreement no,
     * for the per-line picker on the invoice rental-lines table.
     */
    public function searchForTenant(Tenant $tenant, Request $request): JsonResponse
    {
        $q = trim($request->input('q', ''));

        $contracts = LeaseContract::where('tenant_id', $tenant->id)
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('property_name', 'like', "%{$q}%")
                        ->orWhere('unit', 'like', "%{$q}%")
                        ->orWhere('lease_agreement_no', 'like', "%{$q}%");
                });
            })
            ->orderByDesc('lease_start_date')
            ->limit(15)
            ->withReplaced()
            ->get();

        return response()->json($contracts->map(fn ($c) => [
            'id'                 => $c->id,
            'property_name'      => $c->property_name,
            'unit'               => $c->unit ?? '',
            'lease_agreement_no' => $c->lease_agreement_no ?? '',
            'amount'             => $c->rent_per_month ? number_format((float) $c->rent_per_month, 3, '.', '') : '',
            'start'              => $c->lease_start_date ? Carbon::parse($c->lease_start_date)->format('d M Y') : '',
            'end'                => $c->current_end_date?->format('d M Y') ?? '',
            'vat_rate'           => $c->effective_vat_rate,
        ]));
    }

    private function syncTenantName(array &$data): void
    {
        $data['tenant_name'] = Tenant::findOrFail($data['tenant_id'])->name;
    }
}
