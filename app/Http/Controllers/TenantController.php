<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTenantRequest;
use App\Http\Requests\UpdateTenantRequest;
use App\Models\Tenant;
use App\Services\RentScheduleService;
use Illuminate\Http\Request;

class TenantController extends Controller
{
    public function __construct(
        private RentScheduleService $rentSchedule,
    ) {}

    public function index(Request $request)
    {
        // activeLease.propertyUnit for the unit column, invoices.payments for
        // the balance — both loaded up front, because Invoice::balance_due
        // walks the payments and would otherwise be a query per invoice per
        // tenant on a 44-row page.
        $query = Tenant::query()
            ->with(['activeLease.propertyUnit', 'upcomingLease.propertyUnit', 'invoices.payments'])
            ->withExists('leaseContracts');

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('id_cr_number', 'like', "%{$search}%");
            });
        }

        if ($type = $request->input('tenant_type')) {
            $query->where('tenant_type', $type);
        }

        if ($company = $request->input('company_name')) {
            $query->where('company_name', $company);
        }

        if ($status = $request->input('status')) {
            if ($status === 'overdue') {
                $query->whereHas('invoices', fn ($q) => $q->where('status', 'overdue'));
            } elseif ($status === 'paid') {
                $query->whereDoesntHave('invoices', fn ($q) => $q->where('status', 'overdue'))
                      ->whereHas('invoices');
            }
        }

        // The list is who lives here now. People who left stay on file, one
        // choice away. A rent-status link spans everyone, because somebody
        // who moved out can still owe money.
        $view = $request->input('view');
        if (! in_array($view, Tenant::VIEWS, true)) {
            $view = $status ? 'all' : 'current';
        }

        $viewCounts = collect(Tenant::VIEWS)
            ->mapWithKeys(fn ($v) => [$v => (clone $query)->inView($v)->count()])
            ->all();

        // Totals for the cards. They ignore the filters: the cards are not
        // redrawn when the list is filtered.
        $currentTypes = Tenant::inView('current')->toBase()->pluck('tenant_type')->countBy();
        $stats = [
            'current'    => $currentTypes->sum(),
            'individual' => $currentTypes['individual'] ?? 0,
            'company'    => $currentTypes['company'] ?? 0,
            'former'     => Tenant::inView('former')->count(),
        ];

        $query->inView($view);

        if ($sort = $request->input('sort')) {
            $direction = $request->input('direction', 'asc');
            $query->orderBy($sort, $direction);
        } else {
            $query->latest();
        }

        $tenants = $query->paginate(15)->withQueryString();
        $tenants->getCollection()->each(function (Tenant $tenant) {
            $tenant->rentStatus = $tenant->invoices->isEmpty()
                ? null
                : ($tenant->invoices->contains('status', 'overdue') ? 'overdue' : 'paid');
        });

        $companies = Tenant::whereNotNull('company_name')
            ->distinct()
            ->orderBy('company_name')
            ->pluck('company_name');

        return view('tenants.index', compact('tenants', 'stats', 'companies', 'view', 'viewCounts'));
    }

    public function create()
    {
        return redirect()->route('tenants.index');
    }

    public function store(StoreTenantRequest $request)
    {
        Tenant::create($request->validated());

        // Open the group the new tenant is in, so they are on screen.
        return redirect()->route('tenants.index', ['view' => 'none'])
            ->with('success', 'Tenant created. They move to Current tenants once they have a lease contract.');
    }

    public function show(Request $request, Tenant $tenant)
    {
        $tenant->load([
            'leaseContracts' => fn ($q) => $q->orderByDesc('lease_start_date'),
            'invoices'       => fn ($q) => $q->orderByDesc('invoice_date'),
            'ewaBills'       => fn ($q) => $q->orderByDesc('reading_date'),
            'payments.invoice',
            'invoiceNotes.invoice',
        ]);

        $rentSchedule = $this->rentSchedule->build($tenant);

        if ($request->boolean('modal')) {
            return view('tenants._profile', compact('tenant', 'rentSchedule'));
        }

        return view('tenants.show', compact('tenant', 'rentSchedule'));
    }

    public function edit(Tenant $tenant)
    {
        return view('tenants.edit', compact('tenant'));
    }

    public function update(UpdateTenantRequest $request, Tenant $tenant)
    {
        $tenant->update($request->validated());

        return redirect()->route('tenants.index')
            ->with('success', 'Tenant updated successfully.');
    }

    public function destroy(Tenant $tenant)
    {
        $tenant->delete();

        return redirect()->route('tenants.index')
            ->with('success', 'Tenant deleted successfully.');
    }

    public function search(Request $request)
    {
        $q = trim($request->input('q', ''));

        $tenants = Tenant::query()
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('name', 'like', "%{$q}%")
                        ->orWhere('tenant_code', 'like', "%{$q}%")
                        ->orWhere('id_cr_number', 'like', "%{$q}%");
                });
            })
            ->orderBy('name')
            ->limit(15)
            ->get(['id', 'name', 'tenant_code', 'tenant_type', 'address']);

        return response()->json($tenants->map(fn ($t) => [
            'id'          => $t->id,
            'name'        => $t->name,
            'tenant_code' => $t->tenant_code ?? '',
            'tenant_type' => $t->tenant_type,
            'address'     => $t->address ?? '',
        ]));
    }
}
