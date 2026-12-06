@extends('layouts.admin')

@section('title', $floor->floor_name . ' — ' . ($building->property_name ?? 'Floor'))
@section('topbar-title', 'Floor Detail')

@section('page-breadcrumb')
    <a href="{{ url('/dashboard') }}">Home</a>
    <i class="fa-solid fa-chevron-right"></i>
    <a href="{{ route('buildings.index') }}">Buildings</a>
    <i class="fa-solid fa-chevron-right"></i>
    <a href="{{ route('buildings.show', $building) }}?tab=floors">{{ $building->property_name }}</a>
    <i class="fa-solid fa-chevron-right"></i>
    <span>{{ $floor->floor_name }}</span>
@endsection
@section('page-title')
    {{ $floor->floor_name }}
@endsection
@section('page-subtitle')
    In <strong>{{ $building->property_name }}</strong>
    @if($floor->floor_code)
        <span class="badge badge-gold">{{ $floor->floor_code }}</span>
    @endif
    @if($floor->block_name)
        <span class="badge badge-gray">{{ $floor->block_name }}</span>
    @endif
@endsection
@section('page-back')
    <a href="{{ route('buildings.show', $building) }}?tab=floors" class="btn btn-outline" aria-label="Back to Floors">
        <i class="fa-solid fa-arrow-left"></i><span class="pagehead-back-label"> Back to Floors</span>
    </a>
@endsection
@section('page-actions')
    <a href="{{ route('floors.edit', $floor) }}" class="btn btn-primary">
        <i class="fa-regular fa-pen-to-square"></i> Edit Floor
    </a>
@endsection

@section('content')

<div class="stats-grid">
    <div class="stat-card is-figure">
        <div class="stat-card-top">
            <span class="stat-icon gold"><i class="fa-solid fa-door-open" aria-hidden="true"></i></span>
            <span class="stat-lbl">Units</span>
        </div>
        <div class="stat-val">{{ $stats['units'] }}</div>
        <div class="stat-foot">
            @if($stats['declared'])
                <span class="stat-sub">of {{ $stats['declared'] }} this floor is set to</span>
                @if($stats['declared'] > $stats['units'])
                    {{-- Editing the floor is what creates them, so the gap is
                         a thing to act on rather than a number to look at. --}}
                    <a href="{{ route('floors.edit', $floor) }}" class="stat-trend is-down">
                        {{ $stats['declared'] - $stats['units'] }} missing
                    </a>
                @elseif($stats['units'] > $stats['declared'])
                    <span class="stat-trend is-down">{{ $stats['units'] - $stats['declared'] }} over</span>
                @endif
            @else
                <span class="stat-sub">No count set for this floor</span>
            @endif
        </div>
    </div>

    <div class="stat-card is-figure">
        <div class="stat-card-top">
            <span class="stat-icon green"><i class="fa-solid fa-file-signature" aria-hidden="true"></i></span>
            <span class="stat-lbl">Let</span>
        </div>
        <div class="stat-val">{{ $stats['let'] }}</div>
        <div class="stat-foot">
            <span class="stat-sub">{{ $stats['occupancy'] }}% of this floor</span>
        </div>
    </div>

    <div class="stat-card is-figure">
        <div class="stat-card-top">
            <span class="stat-icon gray"><i class="fa-solid fa-key" aria-hidden="true"></i></span>
            <span class="stat-lbl">Vacant</span>
        </div>
        <div class="stat-val">{{ $stats['vacant'] }}</div>
        <div class="stat-foot">
            <span class="stat-sub">{{ $stats['vacant'] === 0 ? 'Fully let' : 'Ready to let' }}</span>
        </div>
    </div>

    <div class="stat-card is-figure">
        <div class="stat-card-top">
            <span class="stat-icon blue"><i class="fa-solid fa-sack-dollar" aria-hidden="true"></i></span>
            <span class="stat-lbl">Rent / month</span>
        </div>
        <div class="stat-val"><span class="stat-cur">BHD</span>{{ number_format($stats['rent'], 3) }}</div>
        <div class="stat-foot">
            <span class="stat-sub">From {{ $stats['let'] }} let unit{{ $stats['let'] === 1 ? '' : 's' }}</span>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div class="card-header-icon"><i class="fa-solid fa-door-open" aria-hidden="true"></i></div>
        <div class="card-header-text">
            <h3 class="card-title">Units on this floor</h3>
            <p class="card-subtitle">{{ $stats['let'] }} let &middot; {{ $stats['vacant'] }} vacant</p>
        </div>
    </div>
    <div class="card-body is-flush">
        @if($units->isNotEmpty())
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Unit</th>
                            <th>Type</th>
                            <th>Condition</th>
                            <th class="num">Rent / month</th>
                            <th>Tenant</th>
                            <th>Status</th>
                            <th class="col-actions">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($units as $unit)
                            <tr data-href="{{ route('property-units.show', $unit) }}">
                                <td data-label="Unit" class="cell-title">{{ $unit->unit_name }}</td>
                                <td data-label="Type" class="cell-muted">{{ $unit->unit_type ?? '—' }}</td>
                                <td data-label="Condition">
                                    @if($unit->unit_condition)
                                        <span class="badge badge-gray">{{ $unit->unit_condition }}</span>
                                    @else
                                        <span class="cell-muted">—</span>
                                    @endif
                                </td>
                                <td data-label="Rent / month" class="num num-strong">
                                    {{ $unit->rent_per_month ? 'BHD '.number_format($unit->rent_per_month, 3) : '—' }}
                                </td>
                                <td data-label="Tenant" class="cell-muted">
                                    {{ $unit->activeContract?->tenant?->name ?? $unit->activeContract?->tenant_name ?? '—' }}
                                </td>
                                <td data-label="Status">
                                    @if($unit->activeContract)
                                        <span class="badge badge-green">Occupied</span>
                                    @else
                                        <span class="badge badge-gray">Vacant</span>
                                    @endif
                                </td>
                                <td data-label="Actions" class="col-actions" onclick="event.stopPropagation()">
                                    {{-- No Delete here on purpose: removing a unit is
                                         done through the floor's own count, where the
                                         let-unit guard lives. --}}
                                    @include('partials.row-actions', ['label' => 'Actions for unit '.$unit->unit_name, 'items' => [
                                        ['label' => 'View unit', 'icon' => 'fa-eye', 'url' => route('property-units.show', $unit)],
                                        ['label' => 'Edit unit', 'icon' => 'fa-pen-to-square', 'url' => route('property-units.edit', $unit)],
                                    ]])
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="empty-state">
                <div class="empty-icon"><i class="fa-solid fa-door-open" aria-hidden="true"></i></div>
                <h4>No units on this floor yet</h4>
                {{-- Setting the count is what creates them now, so the way out
                     of an empty floor is the floor's own form. --}}
                <p>Set how many units this floor has and they are created for you.</p>
                <a href="{{ route('floors.edit', $floor) }}" class="btn btn-primary">Set the unit count</a>
            </div>
        @endif
    </div>
</div>

@endsection
