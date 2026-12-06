@extends('layouts.admin')

@section('title', 'Buildings')
@section('topbar-title', 'Buildings')
@section('topbar-count', number_format($buildings->total()))

@section('page-title', 'Buildings')
@section('page-subtitle', 'Manage all building and property records')
@section('page-actions')
    @include('partials.export-menu', [
        'route'  => 'export.buildings',
        'params' => request()->only(['search','property_type','type_of_ownership']),
        'sub'    => 'All 13 columns, import-ready',
    ])
    <button type="button" class="btn btn-outline" onclick="openImport_buildings()">
        <i class="fa-solid fa-file-import"></i> Import
    </button>
    <button type="button" class="btn btn-primary" onclick="openBuildingModal()">
        <i class="fa-solid fa-plus"></i> Add Building
    </button>
@endsection

@push('styles')
<style>
    /* ── STATS ─────────────────────────────────────────── */

    /* ── FILTER BAR ─────────────────────────────────────── */

    /* ── TABLE ──────────────────────────────────────────── */
    .bldg-code { font-family: 'Outfit', sans-serif; font-weight: 700; color: var(--text-primary); font-size: var(--fs-base); }
    .bldg-sub  { font-size: var(--fs-xs); color: var(--text-muted); margin-top: 2px; }

    /* ── VIEW TOGGLE ────────────────────────────────────── */
    .view-toggle {
        display: flex; align-items: center;
        border: 1.5px solid var(--card-border);
        border-radius: var(--radius-sm);
        overflow: hidden;
        flex-shrink: 0;
    }
    .view-toggle-btn {
        width: 34px; height: 34px;
        display: flex; align-items: center; justify-content: center;
        background: var(--card-bg); border: none; cursor: pointer;
        color: var(--text-muted); font-size: var(--fs-base);
        transition: background 0.15s, color 0.15s;
    }
    .view-toggle-btn:first-child { border-right: 1.5px solid var(--card-border); }
    .view-toggle-btn:hover { background: var(--page-bg); color: var(--text-primary); }
    .view-toggle-btn.active { background: var(--accent); color: var(--text-primary); }

    /* ── VIEW PANELS ────────────────────────────────────── */
    .view-panel { animation: viewFadeIn 0.22s ease both; }
    @keyframes viewFadeIn {
        from { opacity: 0; transform: translateY(6px); }
        to   { opacity: 1; transform: translateY(0); }
    }

    /* ── BUILDINGS CARD GRID ────────────────────────────── */
    .buildings-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(290px, 1fr));
        gap: 20px;
        padding: var(--sp-5);
    }

    /* ── CARD PHOTO AREA ─────────────────────────────────── */
    /* Slides */
    .photo-slides { width: 100%; height: 100%; position: relative; }
    .photo-slide {
        position: absolute; inset: 0;
        opacity: 0; transition: opacity 0.4s ease;
        pointer-events: none;
    }
    .photo-slide.active { opacity: 1; pointer-events: auto; }
    .photo-slide img {
        width: 100%; height: 100%;
        object-fit: cover; display: block;
    }
    /* Carousel arrows */
    .photo-arrow {
        position: absolute; top: 50%; transform: translateY(-50%);
        z-index: 4; width: 28px; height: 28px;
        background: rgba(11,17,32,0.52); backdrop-filter: blur(4px);
        border: 1px solid rgba(255,255,255,0.18);
        border-radius: 50%; cursor: pointer;
        display: flex; align-items: center; justify-content: center;
        color: var(--ink-on-fill); font-size: var(--fs-2xs);
        opacity: 0; transition: opacity 0.2s, background 0.2s;
    }
    .photo-arrow:hover { background: rgba(11,17,32,0.82); }
    .photo-arrow.prev { left: 8px; }
    .photo-arrow.next { right: 8px; }
    .bldg-card-photo:hover .photo-arrow { opacity: 1; }
    /* Dots */
    .photo-dots {
        position: absolute; bottom: 8px; left: 50%; transform: translateX(-50%);
        z-index: 4; display: flex; gap: 5px;
    }
    .photo-dot {
        width: 6px; height: 6px; border-radius: 50%;
        background: rgba(255,255,255,0.45);
        cursor: pointer; transition: background 0.2s, transform 0.2s;
        border: none; padding: 0;
    }
    .photo-dot.active { background: var(--ink-on-fill); transform: scale(1.3); }
    /* Photo count badge */
    .photo-count-badge {
        position: absolute; top: 10px; right: 10px; z-index: 4;
        background: rgba(11,17,32,0.62); backdrop-filter: blur(4px);
        color: var(--ink-on-fill); font-size: var(--fs-2xs); font-weight: 700;
        padding: 3px 8px; border-radius: var(--radius-pill);
        display: flex; align-items: center; gap: 4px;
    }
    /* Placeholder */
    .photo-placeholder {
        width: 100%; height: 100%;
        display: flex; flex-direction: column;
        align-items: center; justify-content: center;
        gap: 8px;
        background:
            radial-gradient(ellipse at 20% 50%, rgba(232,184,109,0.06) 0%, transparent 60%),
            repeating-linear-gradient(
                45deg,
                transparent,
                transparent 18px,
                rgba(var(--card-border-rgb, 200,210,225), 0.25) 18px,
                rgba(var(--card-border-rgb, 200,210,225), 0.25) 19px
            );
    }
    .photo-placeholder i { font-size: 28px; color: var(--text-muted); opacity: 0.35; }
    .photo-placeholder span { font-size: var(--fs-xs); color: var(--text-muted); font-weight: 500; }

    /* ── CARD BODY ───────────────────────────────────────── */
    /* Layout only — the card system owns this card's chrome, padding and
       hover. .bldg-card-body is a column so .bldg-card-stats can pin itself to
       the bottom with margin-top:auto, which is what keeps the floors/units row
       on one line across a grid of cards with different title lengths. */
    .bldg-card-body { gap: 10px; }
    .bldg-card-stats { padding-top: 10px; border-top: 1px solid var(--card-border); margin-top: auto; }
    .bldg-card-actions .btn { flex: 1; justify-content: center; }
    .bldg-card-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; }
    .bldg-card-badges { display: flex; flex-wrap: wrap; gap: 5px; }
    .bldg-card-meta { display: flex; flex-direction: column; gap: 4px; }
    .bldg-card-meta-row {
        display: flex; align-items: center; gap: 7px;
        font-size: var(--fs-sm); color: var(--text-muted);
    }
    .bldg-card-meta-row i { width: 13px; text-align: center; opacity: 0.6; font-size: var(--fs-xs); flex-shrink: 0; }

    /* Occupancy rides the photo, bottom-left, so it clears the photo counter
       in the opposite corner. */
    .bldg-occ-pill { top: auto; right: auto; bottom: 10px; left: 10px; }
    /* Let / vacant split under the unit count. */
    .bldg-occ-split { font-size: var(--fs-2xs); margin-top: 3px; line-height: 1.3; color: var(--text-muted); }
    .bldg-occ-split .is-let { color: var(--tone-success-fg); font-weight: 600; }

    @media (max-width: 768px) {
        .buildings-grid { grid-template-columns: 1fr 1fr; gap: 12px; padding: 14px; }
    }
    @media (max-width: 600px) {
        .buildings-grid { grid-template-columns: 1fr; }
    }

    /* ── MODAL OVERLAY ──────────────────────────────────── */

    /* ── MODAL HEADER ───────────────────────────────────── */

    /* ── STEP PROGRESS ──────────────────────────────────── */
    .step-track {
        display: flex;
        align-items: flex-start;
        margin-bottom: var(--sp-5);
    }
    .step-item {
        flex: 1;
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 6px;
        position: relative;
        cursor: default;
    }
    /* connector line between dot centres */
    .step-item:not(:last-child)::after {
        content: '';
        position: absolute;
        top: 13px;          /* half of 28px dot, minus 1px for line thickness */
        left: 50%;
        right: -50%;
        height: 1.5px;
        background: var(--card-border);
        transition: background 0.4s ease;
        z-index: 0;
    }
    .step-item.done:not(:last-child)::after,
    .step-item.active:not(:last-child)::after { background: var(--accent); }
    .step-dot {
        width: 28px; height: 28px; border-radius: 50%;
        border: 2px solid var(--card-border);
        background: var(--card-bg);
        display: flex; align-items: center; justify-content: center;
        font-family: 'Outfit', sans-serif; font-size: var(--fs-xs); font-weight: 800;
        color: var(--text-muted);
        flex-shrink: 0;
        position: relative; z-index: 1;   /* sits above the connector line */
        transition: all 0.3s ease;
    }
    .step-item.active .step-dot {
        border-color: var(--accent); background: var(--accent);
        color: var(--text-primary); box-shadow: 0 0 0 3px var(--accent-dim);
    }
    .step-item.done .step-dot {
        border-color: var(--accent); background: var(--accent-dim); color: var(--accent);
    }
    .step-name {
        font-size: var(--fs-xs); font-weight: 600; color: var(--text-muted);
        white-space: nowrap; text-align: center;
        transition: color 0.2s;
        position: relative; z-index: 1;
    }
    .step-item.active .step-name { color: var(--accent); }
    .step-item.done  .step-name { color: var(--text-secondary); }

    /* ── MODAL BODY ─────────────────────────────────────── */

    /* ── STEP PANELS ────────────────────────────────────── */
    .step-panel { display: none; padding: 6px 0 16px; }
    .step-panel.active { display: block; animation: stepIn 0.25s ease both; }
    @keyframes stepIn {
        from { opacity: 0; transform: translateX(16px); }
        to   { opacity: 1; transform: translateX(0); }
    }
    .step-panel-heading {
        display: flex; align-items: center; gap: 10px;
        margin-bottom: 18px; padding-bottom: 14px;
        border-bottom: 1px solid var(--card-border);
    }
    .step-panel-icon {
        width: 34px; height: 34px; border-radius: var(--radius-sm);
        background: var(--accent-dim);
        display: flex; align-items: center; justify-content: center;
        color: var(--accent); font-size: var(--fs-base); flex-shrink: 0;
    }
    .step-panel-title { font-family: 'Outfit', sans-serif; font-size: var(--fs-base); font-weight: 700; color: var(--text-primary); }
    .step-panel-sub   { font-size: var(--fs-xs); color: var(--text-muted); margin-top: 1px; }

    /* ── FIELD GRID (modal) ─────────────────────────────── */
    .mfield-grid {
        display: grid; grid-template-columns: repeat(2, 1fr); gap: 16px 20px;
    }
    .mfield-grid .span-2   { grid-column: span 2; }
    .mfield-grid .span-full { grid-column: 1 / -1; }
    .mfield-group { display: flex; flex-direction: column; gap: 0; }
    .mfield-label {
        font-size: var(--fs-xs); font-weight: 700; color: var(--text-secondary);
        letter-spacing: 0.04em; text-transform: uppercase; margin-bottom: 6px;
        display: flex; align-items: center; gap: 3px;
    }
    .mfield-label .req { color: var(--danger); font-size: var(--fs-base); line-height: 1; }
    .mfield-wrap { position: relative; }
    .mfield-icon {
        position: absolute; left: 12px; top: 50%; transform: translateY(-50%);
        color: var(--text-muted); font-size: var(--fs-sm); pointer-events: none; transition: color 0.2s;
    }
    .mfield-wrap:focus-within .mfield-icon { color: var(--accent); }
    .has-micon input, .has-micon select { padding-left: 34px; }
    .mfield-input, .mfield-select {
        width: 100%; padding: 9.5px 13px;
        border: 1.5px solid var(--input-border); border-radius: var(--radius-sm);
        background: var(--input-bg); color: var(--text-primary);
        font-family: 'Plus Jakarta Sans', sans-serif; font-size: var(--fs-base);
        outline: none; appearance: none; -webkit-appearance: none;
        transition: border-color 0.2s, box-shadow 0.2s, background 0.2s;
    }
    .mfield-input::placeholder { color: var(--text-muted); opacity: 0.6; }
    .mfield-input:hover, .mfield-select:hover { border-color: var(--input-border); }
    .mfield-input:focus, .mfield-select:focus {
        border-color: var(--accent); box-shadow: 0 0 0 3px var(--accent-dim); background: var(--tone-warning-bg);
    }
    .mfield-input.is-invalid, .mfield-select.is-invalid {
        border-color: var(--danger); background: var(--tone-danger-bg);
    }
    .mfield-input.is-invalid:focus, .mfield-select.is-invalid:focus {
        box-shadow: 0 0 0 3px rgba(239,68,68,0.12);
    }
    .mfield-select {
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='10' viewBox='0 0 10 10'%3E%3Cpath fill='%2394A3B8' d='M5 7L0.669873 2.5L9.33013 2.5L5 7Z'/%3E%3C/svg%3E");
        background-repeat: no-repeat; background-position: right 12px center; padding-right: 34px; cursor: pointer;
    }
    .mfield-error {
        display: flex; align-items: center; gap: 4px; margin-top: 5px;
        font-size: var(--fs-xs); color: var(--danger); font-weight: 500;
    }

    /* ── CAPACITY TILES (modal) ─────────────────────────── */
    .capacity-row { display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px; }
    .cap-tile:focus-within {
        border-color: var(--accent); box-shadow: 0 0 0 3px var(--accent-dim); background: var(--tone-warning-bg);
    }
    .cap-tile-icon {
        width: 32px; height: 32px; border-radius: 7px;
        background: var(--accent-dim); display: flex; align-items: center; justify-content: center;
        color: var(--accent); font-size: var(--fs-base);
    }
    .cap-tile input {
        width: 100%; border: none; background: transparent; text-align: center;
        font-family: 'Outfit', sans-serif; font-size: var(--fs-xl); font-weight: 800;
        color: var(--text-primary); outline: none; padding: 0; line-height: 1;
        -moz-appearance: textfield;
    }
    .cap-tile input::-webkit-outer-spin-button,
    .cap-tile input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
    .cap-tile input::placeholder { color: var(--text-muted); font-weight: 400; font-size: var(--fs-lg); }

    /* ── MODAL FOOTER ───────────────────────────────────── */
    .modal-footer-left { display: flex; align-items: center; gap: 8px; }
    .modal-footer-right { display: flex; align-items: center; gap: 8px; }
    .step-counter {
        font-size: var(--fs-xs); font-weight: 600; color: var(--text-muted);
        padding: 5px 10px; background: var(--page-bg);
        border-radius: var(--radius-pill); border: 1px solid var(--card-border);
    }
    .step-counter strong { color: var(--accent); }

    @media (max-width: 600px) {
        .mfield-grid { grid-template-columns: 1fr; }
        .mfield-grid .span-2 { grid-column: span 1; }
        .capacity-row { grid-template-columns: 1fr; }
        .step-name { display: none; }
    }
</style>
@endpush

@section('content')

{{-- The two filterable facets, written once. They were spelled out four
     times in this file — both filter selects and both create-form selects —
     so a type you could create was not necessarily a type you could filter
     by, and now the mobile chips read from the same two lines. --}}
@php
    $buildingTypes  = ['Residential', 'Commercial', 'Mixed Use', 'Industrial', 'Retail'];
    $ownershipTypes = ['Owned', 'Leased', 'Joint Venture', 'Managed'];
@endphp

{{-- PAGE HEADER --}}

{{-- ═══════════════════════ MOBILE SCREEN ═══════════════════════
     This screen was the prototype for the shared system — its row, its
     reveal and its bar-draw are now .m-row-card, .ps-reveal and
     .m-row-bar in app-mobile.css. The section order and the reveal queue
     have moved out too, into components/mobile-list: this was the one
     list screen that led with the search pill, which put its Add button
     in a different place than on the other ten.

     Its filters had no mobile path at all — the two selects lived in the
     desktop filter bar and nothing replaced them on the phone. They are
     chips now, two facets in one row with a hairline between them. The
     facets compose (Residential AND Leased), each chip clears itself when
     tapped again, and All drops both while keeping the search. No counts
     on them: the strip directly above already says how many. ── --}}
@php
    $bldType = request('property_type');
    $bldOwn  = request('type_of_ownership');

    /* One chip's link: it carries the other facet and the search through
       untouched, and sets — or, when it is already the active one, clears
       — its own. */
    $bldFacet = function (string $key, string $value) use ($bldType, $bldOwn) {
        $params = ['search' => request('search'), 'property_type' => $bldType, 'type_of_ownership' => $bldOwn];
        $params[$key] = ($params[$key] === $value) ? null : $value;

        return route('buildings.index', array_filter($params));
    };

    $bldChips = [[
        'label'  => 'All',
        'href'   => route('buildings.index', array_filter(['search' => request('search')])),
        'active' => ! $bldType && ! $bldOwn,
    ]];
    foreach ($buildingTypes as $bldOpt) {
        $bldChips[] = ['label' => $bldOpt, 'href' => $bldFacet('property_type', $bldOpt), 'active' => $bldType === $bldOpt];
    }
    $bldChips[] = ['sep' => true];
    foreach ($ownershipTypes as $bldOpt) {
        $bldChips[] = ['label' => $bldOpt, 'href' => $bldFacet('type_of_ownership', $bldOpt), 'active' => $bldOwn === $bldOpt];
    }
@endphp
<x-mobile-list
    :actions="[
        'primary' => ['label' => 'Add a property', 'onclick' => 'openBuildingModal()'],
        'sheet'   => [
            'id'    => 'bldmMoreSheet',
            'title' => 'More',
            'sub'   => 'Import and export this list',
            'items' => [
                ['icon' => 'fa-wand-magic-sparkles', 'label' => 'Smart import',
                 'desc' => 'Bring in properties from a spreadsheet',
                 'onclick' => 'openImport_buildings()'],
                ['icon' => 'fa-file-excel', 'label' => 'Export to Excel',
                 'desc' => 'The list as it is filtered now',
                 'href' => route('export.buildings', array_merge(request()->only(['search','property_type','type_of_ownership']), ['format' => 'xlsx']))],
                ['icon' => 'fa-file-pdf', 'label' => 'Export to PDF',
                 'desc' => 'The list as it is filtered now',
                 'href' => route('export.buildings', array_merge(request()->only(['search','property_type','type_of_ownership']), ['format' => 'pdf']))],
            ],
        ],
    ]"
    :stats="[
        ['value' => $stats['total'],       'label' => 'Total'],
        ['value' => $stats['residential'], 'label' => 'Residential'],
        ['value' => $stats['commercial'],  'label' => 'Commercial'],
    ]"
    :search="[
        'action'      => route('buildings.index'),
        'placeholder' => 'Search property name or code',
        'aria'        => 'Search properties',
        'keep'        => ['property_type', 'type_of_ownership'],
    ]"
    :chips="$bldChips">

    @forelse($buildings as $building)
        @php
            $fin        = $financials[$building->id] ?? null;
            $totalUnits = $building->units_count ?? 0;
            $occupied   = $building->occupied_units_count ?? 0;
            $photo      = $building->images->first()?->thumb_url;
            $occPct     = $fin['occupancy_percent'] ?? \App\Support\Occupancy::percent($occupied, $totalUnits);
            $net        = $fin['net_income'] ?? 0;
            // The three wells said "BHD 0" three times on a portfolio with
            // no ledger yet. The net only earns its place once it is a
            // number worth reading.
            $showNet    = $fin && (int) round($net) !== 0;
        @endphp
        <a href="{{ route('buildings.show', $building) }}" class="m-row-card ps-reveal">
            <span class="m-row-thumb">
                @if($photo)
                    <img src="{{ $photo }}" alt="" loading="lazy">
                @else
                    <i class="fa-regular fa-building" aria-hidden="true"></i>
                @endif
            </span>

            <span class="m-row-text">
                <span class="m-row-title">{{ $building->property_name }}</span>
                <span class="m-row-sub">{{ $building->property_type ?? 'Property' }} &middot; {{ $occupied }} of {{ $totalUnits }} let</span>
                @if($showNet)
                    <span class="m-row-sub {{ $net < 0 ? 'is-down' : 'is-strong' }}">BHD {{ number_format($net, 0) }} net</span>
                @endif
            </span>

            <span class="m-row-occ">
                <span class="m-row-bar">
                    <span class="m-row-bar-fill" style="--ps-pct:{{ $occPct }}%"></span>
                </span>
                <span class="m-row-pct">{{ $occPct }}%</span>
            </span>
            <i class="fa-solid fa-chevron-right m-row-chevron" aria-hidden="true"></i>
        </a>
    @empty
        <div class="m-empty ps-reveal">
            <div class="m-empty-icon"><i class="fa-solid fa-building-circle-exclamation" aria-hidden="true"></i></div>
            <div class="m-empty-title">No properties here</div>
            <div class="m-empty-sub">Try a different search, or add a property.</div>
            <button type="button" onclick="openBuildingModal()" class="m-action-btn primary">
                <i class="fa-solid fa-plus" aria-hidden="true"></i>Add a property
            </button>
        </div>
    @endforelse
</x-mobile-list>

@include('components.expense-sheet')

@include('components.import-modal', [
    'type'        => 'buildings',
    'label'       => 'Buildings',
    'icon'        => 'fa-building',
    'routeName'   => 'import.buildings',
])

@include('components.import-result')

{{-- STATS --}}
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-icon gold"><i class="fa-solid fa-building"></i></span>
            <span class="stat-lbl">Total Buildings</span>
        </div>
        <div class="stat-val">{{ $stats['total'] ?? 0 }}</div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-icon green"><i class="fa-solid fa-house"></i></span>
            <span class="stat-lbl">Residential</span>
        </div>
        <div class="stat-val">{{ $stats['residential'] ?? 0 }}</div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-icon blue"><i class="fa-solid fa-store"></i></span>
            <span class="stat-lbl">Commercial</span>
        </div>
        <div class="stat-val">{{ $stats['commercial'] ?? 0 }}</div>
    </div>
</div>

{{-- FILTER BAR + TABLE CARD --}}
<div class="table-card m-hide-desktop-index">

    <form method="GET" action="{{ route('buildings.index') }}" id="filterForm"
          data-live-filter="#buildings-results">
        <div class="filter-bar">
            <div class="filter-group" style="flex:1;min-width:200px;">
                <label>Search</label>
                <input type="text" name="search" value="{{ request('search') }}"
                    placeholder="Property name, code…">
            </div>
            <div class="filter-group">
                <label>Property Type</label>
                <select name="property_type">
                    <option value="">All Types</option>
                    @foreach($buildingTypes as $type)
                        <option value="{{ $type }}" {{ request('property_type') == $type ? 'selected' : '' }}>{{ $type }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-group">
                <label>Ownership</label>
                <select name="type_of_ownership">
                    <option value="">All Ownership</option>
                    @foreach($ownershipTypes as $own)
                        <option value="{{ $own }}" {{ request('type_of_ownership') == $own ? 'selected' : '' }}>{{ $own }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-actions">
                @if(request()->hasAny(['search','property_type','type_of_ownership']))
                    <a href="{{ route('buildings.index') }}" class="btn btn-outline btn-sm">
                        <i class="fa-solid fa-xmark"></i> Clear
                    </a>
                @endif
                <div class="view-toggle" title="Switch view">
                    <button type="button" class="view-toggle-btn active" id="btnViewRows" onclick="setView('rows')" title="Table view">
                        <i class="fa-solid fa-list"></i>
                    </button>
                    <button type="button" class="view-toggle-btn" id="btnViewCards" onclick="setView('cards')" title="Card view">
                        <i class="fa-solid fa-grip"></i>
                    </button>
                </div>
            </div>
        </div>
    </form>

    {{-- Everything the filter changes, and nothing else: the stat cards above
         count the whole portfolio, not the filtered page. --}}
    <div id="buildings-results" data-live-results>

    {{-- ROWS VIEW --}}
    <div id="view-rows" class="view-panel">
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Property Code</th>
                    <th>Property Name</th>
                    <th>Type</th>
                    <th>Ownership</th>
                    <th>Land Lord</th>
                    <th>Building No. / Road</th>
                    <th>Block / Area</th>
                    <th>Floors</th>
                    <th>Units</th>
                    <th style="text-align:right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($buildings as $building)
                <tr data-href="{{ route('buildings.show', $building) }}" style="cursor:pointer">
                    <td><span class="badge badge-gold">{{ $building->property_code }}</span></td>
                    <td><div class="bldg-code">{{ $building->property_name }}</div></td>
                    <td>
                        @if($building->property_type)
                            <span class="badge badge-blue">{{ $building->property_type }}</span>
                        @else <span style="color:var(--text-muted);">—</span> @endif
                    </td>
                    <td>
                        @if($building->type_of_ownership)
                            <span class="badge badge-gray">{{ $building->type_of_ownership }}</span>
                        @else <span style="color:var(--text-muted);">—</span> @endif
                    </td>
                    <td>
                        @if($building->land_lord_name)
                            <div style="font-size:13px;">{{ $building->land_lord_name }}</div>
                        @else <span style="color:var(--text-muted);">—</span> @endif
                    </td>
                    <td>
                        <div style="font-size:13px;">{{ $building->building_no ?? '—' }}</div>
                        <div style="font-size:11px;color:var(--text-muted);">{{ $building->road ?? '' }}</div>
                    </td>
                    <td>
                        <div style="font-size:13px;">{{ $building->block ?? '—' }}</div>
                        <div style="font-size:11px;color:var(--text-muted);">{{ $building->area ?? '' }}</div>
                    </td>
                    <td>
                        @php $floorCount = $building->total_no_of_floors ?? $building->floors_count; @endphp
                        @if($floorCount)
                            <div style="font-family:'Outfit',sans-serif;font-weight:700;">{{ $floorCount }}</div>
                        @else <span style="color:var(--text-muted);">—</span> @endif
                    </td>
                    <td>
                        @php
                            $unitCount    = $building->total_no_of_units ?? $building->units_count ?? 0;
                            $occupiedCount = $building->occupied_units_count ?? 0;
                        @endphp
                        @if($unitCount)
                            <div style="font-family:'Outfit',sans-serif;font-weight:700;">{{ $unitCount }}</div>
                            <div style="font-size:11px;margin-top:2px;">
                                <span style="color:var(--tone-success-fg);font-weight:600;">{{ $occupiedCount }} occupied</span>
                                @if($unitCount > 0)
                                <span style="color:var(--text-muted);">/ {{ $unitCount - $occupiedCount }} vacant</span>
                                @endif
                            </div>
                        @else <span style="color:var(--text-muted);">—</span> @endif
                    </td>
                    <td onclick="event.stopPropagation()">
                        @include('partials.row-actions', ['label' => 'Actions for '.$building->property_name, 'items' => [
                            ['label' => 'View building',   'icon' => 'fa-eye', 'url' => route('buildings.show', $building)],
                            ['label' => 'View floors',     'icon' => 'fa-layer-group', 'url' => route('buildings.show', $building).'?tab=floors'],
                            ['label' => 'Edit building',   'icon' => 'fa-pen-to-square', 'url' => route('buildings.edit', $building)],
                            ['sep' => true],
                            ['label' => 'Delete building', 'icon' => 'fa-trash-can', 'tone' => 'danger',
                             'action' => route('buildings.destroy', $building), 'method' => 'DELETE',
                             'confirm' => 'Delete '.$building->property_name.'? This cannot be undone.'],
                        ]])
                    </td>
                </tr>
                @empty
                <tr><td colspan="10">
                    <div class="empty-state">
                        <div class="empty-icon"><i class="fa-solid fa-building"></i></div>
                        <h4>No buildings found</h4>
                        <p>Try adjusting your filters or
                            <button type="button" onclick="openBuildingModal()" style="background:none;border:none;cursor:pointer;color:var(--accent);font-weight:600;padding:0;">add a new building</button>.
                        </p>
                    </div>
                </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    </div>{{-- /view-rows --}}

    {{-- CARDS VIEW --}}
    <div id="view-cards" class="view-panel" style="display:none;">
        @if($buildings->isEmpty())
        <div class="empty-state">
            <div class="empty-icon"><i class="fa-solid fa-building"></i></div>
            <h4>No buildings found</h4>
            <p>Try adjusting your filters or
                <button type="button" onclick="openBuildingModal()" style="background:none;border:none;cursor:pointer;color:var(--accent);font-weight:600;padding:0;">add a new building</button>.
            </p>
        </div>
        @else
        <div class="card-grid buildings-grid">
            @foreach($buildings as $building)
            @php
                $typeColors = [
                    'Residential'  => 'var(--chart-income)',
                    'Commercial'   => '#3B82F6',
                    'Mixed Use'    => 'var(--chart-profit)',
                    'Industrial'   => 'var(--chart-debits)',
                    'Retail'       => '#EC4899',
                ];
                $accentColor = $typeColors[$building->property_type ?? ''] ?? 'var(--accent)';
                $floorCount    = $building->total_no_of_floors ?? $building->floors_count  ?? 0;
                $unitCount     = $building->total_no_of_units  ?? $building->units_count  ?? 0;
                $occupiedCount = $building->occupied_units_count ?? 0;
                $images        = $building->images ?? collect();
                $cardId      = 'card-'.$building->id;
                /* Same figures the mobile card and the building's own page use —
                   one source for the maths (DashboardAnalyticsService), so the
                   list and the detail page can never disagree. */
                $fin        = $financials[$building->id] ?? null;
                /* Gated on there being units at all: the snapshot reports 0%
                   for an empty building, and rendering that as "0% occupied"
                   states a fact about nothing. */
                $occupancy  = $unitCount > 0
                    ? (int) ($fin['occupancy_percent'] ?? round($occupiedCount / $unitCount * 100))
                    : null;
            @endphp
            <div class="card is-interactive bldg-card" onclick="window.location='{{ route('buildings.show', $building) }}'">

                {{-- PHOTO AREA --}}
                <div class="card-media bldg-card-photo">
                    <div class="card-media-bar" style="background: linear-gradient(90deg, {{ $accentColor }}, {{ $accentColor }}88);"></div>

                    @if($images->isNotEmpty())
                        <div class="photo-slides" id="{{ $cardId }}-slides">
                            @foreach($images as $i => $img)
                                <div class="photo-slide {{ $i === 0 ? 'active' : '' }}">
                                    <img src="{{ $img->thumb_url }}" alt="Building photo {{ $i + 1 }}" loading="lazy">
                                </div>
                            @endforeach
                        </div>

                        @if($images->count() > 1)
                            <button class="photo-arrow prev" onclick="event.stopPropagation(); photoSlide('{{ $cardId }}', -1)" title="Previous">
                                <i class="fa-solid fa-chevron-left"></i>
                            </button>
                            <button class="photo-arrow next" onclick="event.stopPropagation(); photoSlide('{{ $cardId }}', 1)" title="Next">
                                <i class="fa-solid fa-chevron-right"></i>
                            </button>
                            <div class="photo-dots" id="{{ $cardId }}-dots">
                                @foreach($images as $i => $img)
                                    <button class="photo-dot {{ $i === 0 ? 'active' : '' }}" onclick="event.stopPropagation(); photoGoTo('{{ $cardId }}', {{ $i }})"></button>
                                @endforeach
                            </div>
                        @endif

                        <div class="photo-count-badge">
                            <i class="fa-solid fa-camera" style="font-size:9px;"></i>
                            {{ $images->count() }}
                        </div>
                        @isset($occupancy)
                            <span class="card-media-pill bldg-occ-pill">{{ $occupancy }}% occupied</span>
                        @endisset
                    @else
                        <div class="photo-placeholder">
                            <i class="fa-solid fa-building"></i>
                            <span>No photos yet</span>
                        </div>
                        @isset($occupancy)
                            <span class="card-media-pill bldg-occ-pill">{{ $occupancy }}% occupied</span>
                        @endisset
                    @endif
                </div>

                {{-- CARD BODY --}}
                <div class="card-body is-stack bldg-card-body">
                    <div class="bldg-card-head">
                        <div>
                            <span class="badge badge-gold" style="font-size:11px;margin-bottom:6px;display:inline-block;">{{ $building->property_code }}</span>
                            <div class="card-title">{{ $building->property_name }}</div>
                        </div>
                    </div>
                    <div class="bldg-card-badges">
                        @if($building->property_type)
                            <span class="badge badge-blue">{{ $building->property_type }}</span>
                        @endif
                        @if($building->type_of_ownership)
                            <span class="badge badge-gray">{{ $building->type_of_ownership }}</span>
                        @endif
                    </div>
                    <div class="bldg-card-meta">
                        @if($building->land_lord_name)
                        <div class="bldg-card-meta-row">
                            <i class="fa-solid fa-user-tie"></i>
                            <span>{{ $building->land_lord_name }}</span>
                        </div>
                        @endif
                        @if($building->building_no || $building->road)
                        <div class="bldg-card-meta-row">
                            <i class="fa-solid fa-location-dot"></i>
                            <span>{{ collect([$building->building_no, $building->road])->filter()->implode(', ') }}</span>
                        </div>
                        @endif
                        @if($building->block || $building->area)
                        <div class="bldg-card-meta-row">
                            <i class="fa-solid fa-map"></i>
                            <span>{{ collect([$building->block ? 'Block '.$building->block : null, $building->area])->filter()->implode(' · ') }}</span>
                        </div>
                        @endif
                    </div>
                    <div class="stat-well-row bldg-card-stats">
                        <div class="stat-well">
                            <div class="stat-well-val">{{ $floorCount ?: '—' }}</div>
                            <div class="stat-well-lbl">Floors</div>
                        </div>
                        <div class="stat-well">
                            <div class="stat-well-val">{{ $unitCount ?: '—' }}</div>
                            <div class="stat-well-lbl">Units</div>
                            @if($unitCount > 0)
                            <div class="bldg-occ-split">
                                <span class="is-let">{{ $occupiedCount }} let</span>
                                <span> / {{ $unitCount - $occupiedCount }} vac</span>
                            </div>
                            @endif
                        </div>
                        @if($fin)
                        <div class="stat-well">
                            <div class="stat-well-val {{ $fin['net_income'] < 0 ? 'val-negative' : '' }}">
                                {{ number_format($fin['net_income'], 0) }}
                            </div>
                            <div class="stat-well-lbl">Net / mo</div>
                        </div>
                        @endif
                    </div>
                </div>

                {{-- ACTIONS --}}
                <div class="card-footer bldg-card-actions" onclick="event.stopPropagation()">
                    <a href="{{ route('buildings.show', $building) }}?tab=floors" class="btn btn-outline btn-sm" title="Floors">
                        <i class="fa-solid fa-layer-group"></i>
                    </a>
                    <a href="{{ route('buildings.show', $building) }}" class="btn btn-outline btn-sm">
                        <i class="fa-regular fa-eye"></i>
                    </a>
                    <a href="{{ route('buildings.edit', $building) }}" class="btn btn-outline btn-sm">
                        <i class="fa-regular fa-pen-to-square"></i>
                    </a>
                    <form method="POST" action="{{ route('buildings.destroy', $building) }}"
                          onsubmit="return confirm('Delete this building? This cannot be undone.')">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-danger btn-sm" style="width:100%;">
                            <i class="fa-regular fa-trash-can"></i>
                        </button>
                    </form>
                </div>
            </div>
            @endforeach
        </div>
        @endif
    </div>{{-- /view-cards --}}

    <div class="table-footer">
        <div class="result-count">
            Showing <strong>{{ $buildings->firstItem() ?? 0 }}–{{ $buildings->lastItem() ?? 0 }}</strong>
            of <strong>{{ $buildings->total() }}</strong> buildings
        </div>
        {{ $buildings->links() }}
    </div>

    </div>{{-- /buildings-results --}}

</div>

{{-- ═══════════════════════════════════════════════════════
     ADD BUILDING — MULTI-STEP MODAL
═══════════════════════════════════════════════════════ --}}
@php
    $visibleFields = collect($formFields ?? [])
        ->filter(fn($f) => !empty($f['visible']))
        ->pluck('name')->all();
    $showAll = empty($visibleFields);
    $mshow = fn(string $f) => $showAll || in_array($f, $visibleFields);
    $mval  = fn(string $f, $d = '') => old($f, $d);
@endphp

<div class="modal-overlay" id="buildingModal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">

    <div class="modal-box" style="--modal-w:680px">

        {{-- HEADER --}}
        <div class="modal-header">
            <div class="modal-header-top">
                <div class="modal-header-icon"><i class="fa-solid fa-building"></i></div>
                <div class="modal-header-text">
                    <div class="modal-header-title" id="modalTitle">Add New Building</div>
                    <div class="modal-header-sub">Fill in the sections below to register a property</div>
                </div>
                <button type="button" class="modal-close-btn" onclick="closeBuildingModal()" aria-label="Close">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            {{-- STEP TRACK --}}
            <div class="step-track" id="stepTrack">
                <div class="step-item active" data-step="1">
                    <div class="step-dot">1</div>
                    <span class="step-name">Property</span>
                </div>
                <div class="step-item" data-step="2">
                    <div class="step-dot">2</div>
                    <span class="step-name">Address</span>
                </div>
                <div class="step-item" data-step="3">
                    <div class="step-dot">3</div>
                    <span class="step-name">Capacity</span>
                </div>
            </div>
        </div>

        {{-- BODY --}}
        <div class="modal-body">
            <form method="POST" action="{{ route('buildings.store') }}" id="addBuildingForm" novalidate>
                @csrf

                {{-- STEP 1: PROPERTY INFORMATION --}}
                <div class="step-panel active" id="panel-1">
                    <div class="step-panel-heading">
                        <div class="step-panel-icon"><i class="fa-solid fa-building"></i></div>
                        <div>
                            <div class="step-panel-title">Property Information</div>
                            <div class="step-panel-sub">Core identity and ownership details</div>
                        </div>
                    </div>
                    <div class="mfield-grid">

                        @if($mshow('property_name'))
                        <div class="mfield-group">
                            <label class="mfield-label">Property Name <span class="req">*</span></label>
                            <div class="mfield-wrap has-micon">
                                <i class="fa-solid fa-tag mfield-icon"></i>
                                <input type="text" name="property_name"
                                    class="mfield-input {{ $errors->has('property_name') ? 'is-invalid' : '' }}"
                                    value="{{ $mval('property_name') }}"
                                    placeholder="e.g. Miknas Plaza 2"
                                    required maxlength="255">
                            </div>
                            @error('property_name')
                                <div class="mfield-error"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>
                            @enderror
                        </div>
                        @endif

                        @if($mshow('property_code'))
                        <div class="mfield-group">
                            <label class="mfield-label">Property Code <span class="req">*</span></label>
                            <div class="mfield-wrap has-micon">
                                <i class="fa-solid fa-barcode mfield-icon"></i>
                                <input type="text" name="property_code"
                                    class="mfield-input {{ $errors->has('property_code') ? 'is-invalid' : '' }}"
                                    value="{{ $mval('property_code') }}"
                                    placeholder="e.g. MP2"
                                    required maxlength="10" id="mCodeInput"
                                    style="text-transform:uppercase;font-weight:600;letter-spacing:0.05em;">
                            </div>
                            @error('property_code')
                                <div class="mfield-error"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>
                            @enderror
                        </div>
                        @endif

                        @if($mshow('type_of_ownership'))
                        <div class="mfield-group">
                            <label class="mfield-label">Type of Ownership</label>
                            <div class="mfield-wrap">
                                <select name="type_of_ownership" class="mfield-select {{ $errors->has('type_of_ownership') ? 'is-invalid' : '' }}">
                                    <option value="">Select…</option>
                                    @foreach($ownershipTypes as $opt)
                                        <option value="{{ $opt }}" {{ $mval('type_of_ownership') == $opt ? 'selected' : '' }}>{{ $opt }}</option>
                                    @endforeach
                                </select>
                            </div>
                            @error('type_of_ownership')
                                <div class="mfield-error"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>
                            @enderror
                        </div>
                        @endif

                        @if($mshow('property_type'))
                        <div class="mfield-group">
                            <label class="mfield-label">Property Type</label>
                            <div class="mfield-wrap">
                                <select name="property_type" class="mfield-select {{ $errors->has('property_type') ? 'is-invalid' : '' }}">
                                    <option value="">Select…</option>
                                    @foreach($buildingTypes as $opt)
                                        <option value="{{ $opt }}" {{ $mval('property_type') == $opt ? 'selected' : '' }}>{{ $opt }}</option>
                                    @endforeach
                                </select>
                            </div>
                            @error('property_type')
                                <div class="mfield-error"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>
                            @enderror
                        </div>
                        @endif

                        @if($mshow('land_lord_name'))
                        <div class="mfield-group span-2">
                            <label class="mfield-label">Landlord Name</label>
                            <div class="mfield-wrap has-micon">
                                <i class="fa-solid fa-user-tie mfield-icon"></i>
                                <input type="text" name="land_lord_name"
                                    class="mfield-input {{ $errors->has('land_lord_name') ? 'is-invalid' : '' }}"
                                    value="{{ $mval('land_lord_name') }}"
                                    placeholder="e.g. Akram Miknas"
                                    maxlength="255">
                            </div>
                            @error('land_lord_name')
                                <div class="mfield-error"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>
                            @enderror
                        </div>
                        @endif

                    </div>
                </div>

                {{-- STEP 2: ADDRESS --}}
                <div class="step-panel" id="panel-2">
                    <div class="step-panel-heading">
                        <div class="step-panel-icon"><i class="fa-solid fa-location-dot"></i></div>
                        <div>
                            <div class="step-panel-title">Address</div>
                            <div class="step-panel-sub">Physical location of the building</div>
                        </div>
                    </div>
                    <div class="mfield-grid">

                        @if($mshow('building_no'))
                        <div class="mfield-group">
                            <label class="mfield-label">Building No.</label>
                            <div class="mfield-wrap has-micon">
                                <i class="fa-solid fa-hashtag mfield-icon"></i>
                                <input type="number" name="building_no"
                                    class="mfield-input {{ $errors->has('building_no') ? 'is-invalid' : '' }}"
                                    value="{{ $mval('building_no') }}" placeholder="202" min="0">
                            </div>
                            @error('building_no')
                                <div class="mfield-error"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>
                            @enderror
                        </div>
                        @endif

                        @if($mshow('block'))
                        <div class="mfield-group">
                            <label class="mfield-label">Block</label>
                            <div class="mfield-wrap has-micon">
                                <i class="fa-solid fa-table-cells mfield-icon"></i>
                                <input type="number" name="block"
                                    class="mfield-input {{ $errors->has('block') ? 'is-invalid' : '' }}"
                                    value="{{ $mval('block') }}" placeholder="324" min="0">
                            </div>
                            @error('block')
                                <div class="mfield-error"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>
                            @enderror
                        </div>
                        @endif

                        @if($mshow('road'))
                        <div class="mfield-group span-2">
                            <label class="mfield-label">Road / Street</label>
                            <div class="mfield-wrap has-micon">
                                <i class="fa-solid fa-road mfield-icon"></i>
                                <input type="text" name="road"
                                    class="mfield-input {{ $errors->has('road') ? 'is-invalid' : '' }}"
                                    value="{{ $mval('road') }}"
                                    placeholder="e.g. Avenue 0022" maxlength="255">
                            </div>
                            @error('road')
                                <div class="mfield-error"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>
                            @enderror
                        </div>
                        @endif

                        @if($mshow('area'))
                        <div class="mfield-group">
                            <label class="mfield-label">Area / District</label>
                            <div class="mfield-wrap has-micon">
                                <i class="fa-solid fa-map mfield-icon"></i>
                                <input type="text" name="area"
                                    class="mfield-input {{ $errors->has('area') ? 'is-invalid' : '' }}"
                                    value="{{ $mval('area') }}"
                                    placeholder="e.g. Capital Governorate" maxlength="255">
                            </div>
                            @error('area')
                                <div class="mfield-error"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>
                            @enderror
                        </div>
                        @endif

                        @if($mshow('city'))
                        <div class="mfield-group">
                            <label class="mfield-label">City</label>
                            <div class="mfield-wrap has-micon">
                                <i class="fa-solid fa-city mfield-icon"></i>
                                <input type="text" name="city"
                                    class="mfield-input {{ $errors->has('city') ? 'is-invalid' : '' }}"
                                    value="{{ $mval('city') }}"
                                    placeholder="e.g. Manama" maxlength="255">
                            </div>
                            @error('city')
                                <div class="mfield-error"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>
                            @enderror
                        </div>
                        @endif

                    </div>
                </div>

                {{-- STEP 3: CAPACITY --}}
                <div class="step-panel" id="panel-3">
                    <div class="step-panel-heading">
                        <div class="step-panel-icon"><i class="fa-solid fa-layer-group"></i></div>
                        <div>
                            <div class="step-panel-title">Capacity</div>
                            <div class="step-panel-sub">Building size — enter 0 if not applicable</div>
                        </div>
                    </div>
                    <div class="capacity-row">

                        @if($mshow('total_no_of_blocks'))
                        <div class="stat-well">
                            <div class="stat-well-icon"><i class="fa-solid fa-cubes-stacked"></i></div>
                            <div class="stat-well-lbl">Blocks</div>
                            <input type="number" name="total_no_of_blocks"
                                value="{{ $mval('total_no_of_blocks') }}" placeholder="0" min="0">
                            @error('total_no_of_blocks')
                                <div class="mfield-error" style="font-size:10.5px;text-align:left;"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>
                            @enderror
                        </div>
                        @endif

                        @if($mshow('total_no_of_floors'))
                        <div class="stat-well">
                            <div class="stat-well-icon"><i class="fa-solid fa-layer-group"></i></div>
                            <div class="stat-well-lbl">Floors</div>
                            <input type="number" name="total_no_of_floors"
                                value="{{ $mval('total_no_of_floors') }}" placeholder="0" min="0">
                            @error('total_no_of_floors')
                                <div class="mfield-error" style="font-size:10.5px;text-align:left;"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>
                            @enderror
                        </div>
                        @endif

                        @if($mshow('total_no_of_units'))
                        <div class="stat-well">
                            <div class="stat-well-icon"><i class="fa-solid fa-door-open"></i></div>
                            <div class="stat-well-lbl">Units</div>
                            <input type="number" name="total_no_of_units"
                                value="{{ $mval('total_no_of_units') }}" placeholder="0" min="0">
                            @error('total_no_of_units')
                                <div class="mfield-error" style="font-size:10.5px;text-align:left;"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>
                            @enderror
                        </div>
                        @endif

                    </div>
                </div>

                {{-- CUSTOM FIELDS (always in last panel) --}}
                @if(count($customFieldDefs ?? []) > 0)
                <div class="step-panel" id="panel-4">
                    <div class="step-panel-heading">
                        <div class="step-panel-icon"><i class="fa-solid fa-puzzle-piece"></i></div>
                        <div>
                            <div class="step-panel-title">Custom Fields</div>
                            <div class="step-panel-sub">Additional configured fields</div>
                        </div>
                    </div>
                    <div class="mfield-grid">
                        @foreach($customFieldDefs as $def)
                            @if($showAll || in_array($def->name, $visibleFields))
                            @php $cfv = old('custom_fields.'.$def->name, ''); @endphp
                            <div class="mfield-group {{ $def->field_type === 'textarea' ? 'span-full' : '' }}">
                                <label class="mfield-label">
                                    {{ $def->label }}
                                    @if($def->is_required) <span class="req">*</span> @endif
                                </label>
                                <div class="mfield-wrap">
                                    @if($def->field_type === 'text')
                                        <input type="text" name="custom_fields[{{ $def->name }}]" class="mfield-input" value="{{ $cfv }}" {{ $def->is_required ? 'required' : '' }}>
                                    @elseif($def->field_type === 'number')
                                        <input type="number" name="custom_fields[{{ $def->name }}]" class="mfield-input" value="{{ $cfv }}" {{ $def->is_required ? 'required' : '' }}>
                                    @elseif($def->field_type === 'date')
                                        <input type="date" name="custom_fields[{{ $def->name }}]" class="mfield-input" value="{{ $cfv }}" {{ $def->is_required ? 'required' : '' }}>
                                    @elseif($def->field_type === 'select')
                                        <select name="custom_fields[{{ $def->name }}]" class="mfield-select" {{ $def->is_required ? 'required' : '' }}>
                                            <option value="">Select…</option>
                                            @foreach($def->options ?? [] as $opt)
                                                <option value="{{ $opt }}" {{ $cfv == $opt ? 'selected' : '' }}>{{ $opt }}</option>
                                            @endforeach
                                        </select>
                                    @endif
                                </div>
                                @error('custom_fields.'.$def->name)
                                    <div class="mfield-error"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>
                                @enderror
                            </div>
                            @endif
                        @endforeach
                    </div>
                </div>
                @endif

            </form>{{-- /addBuildingForm --}}
        </div>{{-- /modal-body --}}

        {{-- FOOTER --}}
        <div class="modal-footer">
            <div class="modal-footer-left">
                <button type="button" class="btn btn-outline" onclick="closeBuildingModal()" id="modalCancelBtn">
                    <i class="fa-solid fa-xmark"></i> Cancel
                </button>
                <button type="button" class="btn btn-outline" id="modalBackBtn" style="display:none;" onclick="modalPrevStep()">
                    <i class="fa-solid fa-arrow-left"></i> Back
                </button>
            </div>
            <div class="modal-footer-right">
                <span class="step-counter" id="stepCounter">Step <strong>1</strong> of <strong id="totalStepsDisplay">3</strong></span>
                <button type="button" class="btn btn-primary" id="modalNextBtn" onclick="modalNextStep()">
                    Next Step <i class="fa-solid fa-arrow-right"></i>
                </button>
                <button type="submit" form="addBuildingForm" class="btn btn-primary btn-lg" id="modalSubmitBtn" style="display:none;" onclick="handleModalSubmit(this)">
                    <i class="fa-solid fa-floppy-disk"></i> Create Building
                </button>
            </div>
        </div>

    </div>{{-- /modal-box --}}
</div>{{-- /modal-overlay --}}

@endsection

@push('scripts')
<script>
// ── CARD PHOTO CAROUSEL ───────────────────────────────────
const photoState = {};

function photoSlide(cardId, dir) {
    const slides = document.querySelectorAll(`#${cardId}-slides .photo-slide`);
    if (!slides.length) return;
    const cur = photoState[cardId] ?? 0;
    const next = (cur + dir + slides.length) % slides.length;
    photoGoTo(cardId, next);
}

function photoGoTo(cardId, idx) {
    const slides = document.querySelectorAll(`#${cardId}-slides .photo-slide`);
    const dots   = document.querySelectorAll(`#${cardId}-dots .photo-dot`);
    slides.forEach((s, i) => s.classList.toggle('active', i === idx));
    dots.forEach((d, i)   => d.classList.toggle('active', i === idx));
    photoState[cardId] = idx;
}

// ── VIEW TOGGLE ───────────────────────────────────────────
function setView(mode) {
    const rows  = document.getElementById('view-rows');
    const cards = document.getElementById('view-cards');
    const btnRows  = document.getElementById('btnViewRows');
    const btnCards = document.getElementById('btnViewCards');

    if (mode === 'cards') {
        rows.style.display  = 'none';
        cards.style.display = 'block';
        btnRows.classList.remove('active');
        btnCards.classList.add('active');
    } else {
        cards.style.display = 'none';
        rows.style.display  = 'block';
        btnCards.classList.remove('active');
        btnRows.classList.add('active');
    }
    localStorage.setItem('buildings_view', mode);
}

// Restore saved view on load
function restoreView() {
    const saved = localStorage.getItem('buildings_view');
    if (saved === 'cards') setView('cards');
}
restoreView();

// Both panels are inside the swapped region, so a filtered result arrives
// back at the default (rows). Put the reader's chosen view back on it.
// The carousels themselves need nothing — they are inline handlers that look
// their slides up by id — but the slide each card is parked on is tracked
// here, and the fresh cards all arrive showing their first photo.
document.addEventListener('live-filter:updated', function () {
    restoreView();
    Object.keys(photoState).forEach(function (k) { delete photoState[k]; });
});

// ── MODAL STATE ───────────────────────────────────────────
let currentStep = 1;
const totalSteps = {{ count($customFieldDefs ?? []) > 0 ? 4 : 3 }};
document.getElementById('totalStepsDisplay').textContent = totalSteps;

function openBuildingModal(startStep) {
    currentStep = startStep || 1;
    renderStep();
    const overlay = document.getElementById('buildingModal');
    overlay.classList.add('open');
    document.body.style.overflow = 'hidden';
    // Focus first input of current step after animation
    setTimeout(() => {
        const panel = document.getElementById('panel-' + currentStep);
        if (panel) {
            const first = panel.querySelector('input, select, textarea');
            if (first) first.focus();
        }
    }, 320);
}

function closeBuildingModal() {
    document.getElementById('buildingModal').classList.remove('open');
    document.body.style.overflow = '';
}

// Close on overlay click (outside modal box)
document.getElementById('buildingModal').addEventListener('click', function(e) {
    if (e.target === this) closeBuildingModal();
});

// Close on Escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape' && document.getElementById('buildingModal').classList.contains('open')) {
        closeBuildingModal();
    }
});

function renderStep() {
    // Panels
    document.querySelectorAll('.step-panel').forEach(p => p.classList.remove('active'));
    const panel = document.getElementById('panel-' + currentStep);
    if (panel) panel.classList.add('active');

    // Step track dots
    document.querySelectorAll('#stepTrack .step-item').forEach(item => {
        const s = parseInt(item.dataset.step);
        item.classList.remove('active', 'done');
        if (s === currentStep) item.classList.add('active');
        else if (s < currentStep) item.classList.add('done');
    });

    // Footer buttons
    const isLast = currentStep === totalSteps;
    document.getElementById('modalBackBtn').style.display  = currentStep > 1 ? 'inline-flex' : 'none';
    document.getElementById('modalNextBtn').style.display  = isLast ? 'none' : 'inline-flex';
    document.getElementById('modalSubmitBtn').style.display = isLast ? 'inline-flex' : 'none';

    // Step counter
    document.getElementById('stepCounter').innerHTML =
        'Step <strong>' + currentStep + '</strong> of <strong>' + totalSteps + '</strong>';
}

function validateCurrentStep() {
    const panel = document.getElementById('panel-' + currentStep);
    if (!panel) return true;
    const required = panel.querySelectorAll('[required]');
    let valid = true;
    required.forEach(field => {
        field.classList.remove('is-invalid');
        if (!field.value.trim()) {
            field.classList.add('is-invalid');
            valid = false;
            field.focus();
        }
    });
    return valid;
}

function modalNextStep() {
    if (!validateCurrentStep()) return;
    if (currentStep < totalSteps) {
        currentStep++;
        renderStep();
        document.getElementById('buildingModal').querySelector('.modal-body').scrollTop = 0;
    }
}

function modalPrevStep() {
    if (currentStep > 1) {
        currentStep--;
        renderStep();
        document.getElementById('buildingModal').querySelector('.modal-body').scrollTop = 0;
    }
}

function handleModalSubmit(btn) {
    if (!validateCurrentStep()) return;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Saving…';
    document.getElementById('addBuildingForm').submit();
}

// Auto-uppercase property code
const codeInput = document.getElementById('mCodeInput');
if (codeInput) {
    codeInput.addEventListener('input', function() {
        const pos = this.selectionStart;
        this.value = this.value.toUpperCase();
        this.setSelectionRange(pos, pos);
    });
}

// ── AUTO-OPEN MODAL ON VALIDATION ERRORS ─────────────────
@if($errors->any())
(function () {
    // Determine which step has the first error
    const step1Fields = ['property_name','property_code','type_of_ownership','property_type','land_lord_name'];
    const step2Fields = ['building_no','block','road','area','city'];
    const errorKeys = @json($errors->keys());
    let startStep = 3; // default to last
    for (const key of errorKeys) {
        if (step1Fields.includes(key)) { startStep = 1; break; }
        if (step2Fields.includes(key)) { startStep = 2; break; }
    }
    openBuildingModal(startStep);
})();
@endif
</script>
@endpush
