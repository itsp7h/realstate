@extends('layouts.admin')

@section('title', $leaseContract->lease_agreement_no . ' — Lease Contract')
@section('topbar-title', 'Lease Contract Detail')

@push('styles')
<style>
.contract-hero { display: flex; align-items: flex-start; gap: 20px; margin-bottom: var(--sp-5); flex-wrap: wrap; }
.contract-icon-wrap {
    width: 64px; height: 64px; border-radius: var(--radius);
    background: var(--accent-dim); color: var(--accent);
    display: flex; align-items: center; justify-content: center;
    font-size: 26px; flex-shrink: 0;
    border: 2px solid var(--accent);
}
.contract-agr-no {
    font-family: 'Outfit', sans-serif; font-size: 22px; font-weight: 800;
    color: var(--text-primary); line-height: 1.2;
}
.contract-meta { display: flex; align-items: center; gap: 10px; margin-top: 6px; flex-wrap: wrap; }
.hero-actions { margin-left: auto; display: flex; gap: 10px; flex-wrap: wrap; }

.lease-progress-wrap { margin-top: var(--sp-3); }
.lease-progress-labels { display: flex; justify-content: space-between; margin-top: 6px; }
.lease-progress-labels span { font-size: var(--fs-xs); color: var(--text-muted); }
</style>
@endpush

@section('content')

@section('page-breadcrumb')
    <a href="{{ url('/dashboard') }}">Home</a>
    <i class="fa-solid fa-chevron-right"></i>
    <a href="{{ route('lease-contracts.index') }}">Lease Contracts</a>
    <i class="fa-solid fa-chevron-right"></i>
    <span>{{ $leaseContract->lease_agreement_no }}</span>
@endsection
@section('page-title', 'Contract Detail')
@section('page-subtitle')
    Full breakdown of lease agreement {{ $leaseContract->lease_agreement_no }}
@endsection
@section('page-back')
    <a href="{{ route('lease-contracts.index') }}" class="btn btn-outline" aria-label="Back">
        <i class="fa-solid fa-arrow-left"></i><span class="pagehead-back-label"> Back</span>
    </a>
@endsection




{{-- HERO --}}
<div class="card is-hero contract-hero">
    <div class="contract-icon-wrap">
        <i class="fa-solid fa-file-contract"></i>
    </div>
    <div style="flex:1;min-width:0;">
        <div class="contract-agr-no">{{ $leaseContract->lease_agreement_no }}</div>
        <div class="contract-meta">
            @php
                $statusMap = [
                    'active'   => ['class'=>'active',   'icon'=>'fa-circle-check',   'label'=>'Active'],
                    'expiring' => ['class'=>'expiring', 'icon'=>'fa-circle-exclamation','label'=>'Expiring Soon'],
                    'expired'  => ['class'=>'expired',  'icon'=>'fa-circle-xmark',   'label'=>'Expired'],
                    'upcoming' => ['class'=>'upcoming', 'icon'=>'fa-circle-arrow-right','label'=>'Upcoming'],
                ];
                $s = $statusMap[$leaseContract->status] ?? $statusMap['expired'];
            @endphp
            <span class="status-badge {{ $s['class'] }}">
                <i class="fa-solid {{ $s['icon'] }}"></i> {{ $s['label'] }}
            </span>
            @if($leaseContract->property_name)
                <span style="font-size:13px;color:var(--text-muted);">
                    <i class="fa-solid fa-building" style="margin-right:4px;"></i>{{ $leaseContract->property_name }}
                </span>
            @endif
            <span style="font-size:13px;color:var(--text-muted);">
                <i class="fa-regular fa-calendar" style="margin-right:4px;"></i>
                {{ $leaseContract->date?->format('d M Y') ?? '—' }}
            </span>
        </div>
        {{-- Lease progress bar --}}
        @if($leaseContract->lease_start_date && $leaseContract->lease_end_date)
        @php
            $start = $leaseContract->lease_start_date->timestamp;
            $end   = $leaseContract->lease_end_date->timestamp;
            $now   = now()->timestamp;
            $total = max($end - $start, 1);
            $elapsed = min(max($now - $start, 0), $total);
            $pct = round(($elapsed / $total) * 100);
        @endphp
        <div class="lease-progress-wrap">
            <div class="progress">
                <div class="progress-bar" style="width:{{ $pct }}%;"></div>
            </div>
            <div class="lease-progress-labels">
                <span>{{ $leaseContract->lease_start_date->format('d M Y') }}</span>
                <span>{{ $pct }}% elapsed</span>
                <span>{{ $leaseContract->lease_end_date->format('d M Y') }}</span>
            </div>
        </div>
        @endif
    </div>
    <div class="hero-actions">
        <a href="{{ route('lease-contracts.edit', $leaseContract) }}" class="btn btn-primary">
            <i class="fa-solid fa-pen"></i> Edit
        </a>
        <form method="POST" action="{{ route('lease-contracts.destroy', $leaseContract) }}"
              onsubmit="return confirm('Delete this contract permanently?')" style="display:inline;">
            @csrf @method('DELETE')
            <button type="submit" class="btn btn-danger">
                <i class="fa-solid fa-trash"></i> Delete
            </button>
        </form>
    </div>
</div>

{{-- ── TENANT & CONTRACT ─────────────────────────────────────── --}}
<div class="card">
    <div class="card-header">
        <div class="card-header-icon is-warning"><i class="fa-solid fa-file-contract"></i></div>
        <h3>Contract &amp; Tenant</h3>
    </div>
    <div class="card-body">
        <div class="detail-grid">

            <div class="detail-item">
                <div class="detail-label">Agreement No.</div>
                <div class="detail-value">{{ $leaseContract->lease_agreement_no }}</div>
            </div>

            <div class="detail-item">
                <div class="detail-label">Date</div>
                <div class="detail-value">{{ $leaseContract->date?->format('d M Y') ?? '—' }}</div>
            </div>

            <div class="detail-item">
                <div class="detail-label">Tenant Name</div>
                <div class="detail-value {{ !$leaseContract->tenant_name ? 'is-empty' : '' }}">
                    @if($leaseContract->tenant)
                        <a href="{{ route('tenants.show', $leaseContract->tenant) }}">{{ $leaseContract->tenant_name }}</a>
                    @else
                        {{ $leaseContract->tenant_name ?: '—' }}
                    @endif
                </div>
            </div>

            <div class="detail-item">
                <div class="detail-label">Description</div>
                <div class="detail-value {{ !$leaseContract->description ? 'is-empty' : '' }}">
                    {{ $leaseContract->description ?: 'Not specified' }}
                </div>
            </div>

        </div>
    </div>
</div>

{{-- ── REMARKS ─────────────────────────────────────────
     Here rather than at the foot of the page: a note saying "pays late,
     always chase on the 5th" changes how the rent terms below it read,
     so it has to arrive before them. The tenant's own remark comes along
     because it is about the same arrangement — see app-core §4.3d. --}}
{{-- The contract's own remark names the flat and building it covers. The
     property location card further down says the same thing, but a reader
     should not have to scroll past the remark to learn what it is about. --}}
<x-remarks-panel :entries="array_filter([
    [
        'own'      => true,
        'source'   => 'On this contract',
        'meta'     => $leaseContract->place ?: null,
        'value'    => $leaseContract->remarks,
        'edit'     => route('lease-contracts.edit', [$leaseContract, 'focus' => 'remarks']),
        'addLabel' => 'Add a remark to this contract',
    ],
    $leaseContract->tenant ? [
        'source' => 'On the tenant — '.$leaseContract->tenant->name,
        'meta'   => 'Shows on every lease this tenant holds',
        'href'   => route('tenants.show', $leaseContract->tenant),
        'value'  => $leaseContract->tenant->remarks,
        'edit'   => route('tenants.edit', [$leaseContract->tenant, 'focus' => 'remarks']),
    ] : null,
])" />

{{-- ── PROPERTY LOCATION ─────────────────────────────────────── --}}
<div class="card">
    <div class="card-header">
        <div class="card-header-icon is-success"><i class="fa-solid fa-location-dot"></i></div>
        <h3>Property Location</h3>
    </div>
    <div class="card-body">
        <div class="detail-grid">

            <div class="detail-item">
                <div class="detail-label">Property Name</div>
                <div class="detail-value {{ !$leaseContract->property_name ? 'is-empty' : '' }}">{{ $leaseContract->property_name ?: '—' }}</div>
            </div>

            <div class="detail-item">
                <div class="detail-label">Property Code</div>
                <div class="detail-value {{ !$leaseContract->property_code ? 'is-empty' : '' }}">{{ $leaseContract->property_code ?: '—' }}</div>
            </div>

            <div class="detail-item">
                <div class="detail-label">Block</div>
                <div class="detail-value {{ !$leaseContract->block_name ? 'is-empty' : '' }}">
                    {{ $leaseContract->block_name ?: '—' }}
                    @if($leaseContract->block_code) <span style="font-size:11px;color:var(--text-muted);margin-left:4px;">({{ $leaseContract->block_code }})</span> @endif
                </div>
            </div>

            <div class="detail-item">
                <div class="detail-label">Floor</div>
                <div class="detail-value {{ !$leaseContract->floor_name ? 'is-empty' : '' }}">
                    {{ $leaseContract->floor_name ?: '—' }}
                    @if($leaseContract->floor_code) <span style="font-size:11px;color:var(--text-muted);margin-left:4px;">({{ $leaseContract->floor_code }})</span> @endif
                </div>
            </div>

            <div class="detail-item">
                <div class="detail-label">Unit</div>
                <div class="detail-value {{ !$leaseContract->unit ? 'is-empty' : '' }}">
                    @if($leaseContract->propertyUnit)
                        <a href="{{ route('property-units.show', $leaseContract->propertyUnit) }}">{{ $leaseContract->unit ?: $leaseContract->propertyUnit->unit_name }}</a>
                    @else
                        {{ $leaseContract->unit ?: '—' }}
                    @endif
                </div>
            </div>

        </div>
    </div>
</div>

{{-- ── LEASE TERM ────────────────────────────────────────────── --}}
<div class="card">
    <div class="card-header">
        <div class="card-header-icon is-info"><i class="fa-solid fa-calendar-days"></i></div>
        <h3>Lease Term</h3>
    </div>
    <div class="card-body">
        <div class="detail-grid">

            <div class="detail-item">
                <div class="detail-label">Start Date</div>
                <div class="detail-value">{{ $leaseContract->lease_start_date?->format('d M Y') ?? '—' }}</div>
            </div>

            <div class="detail-item">
                <div class="detail-label">End Date</div>
                <div class="detail-value">{{ $leaseContract->lease_end_date?->format('d M Y') ?? '—' }}</div>
            </div>

            <div class="detail-item">
                <div class="detail-label">Break Date</div>
                <div class="detail-value {{ !$leaseContract->lease_break_date ? 'is-empty' : '' }}">{{ $leaseContract->lease_break_date?->format('d M Y') ?? 'None' }}</div>
            </div>

            <div class="detail-item">
                <div class="detail-label">Notice Period</div>
                <div class="detail-value {{ !$leaseContract->notice_period ? 'is-empty' : '' }}">{{ $leaseContract->notice_period ?: 'Not specified' }}</div>
            </div>

            @if($leaseContract->lease_start_date && $leaseContract->lease_end_date)
            <div class="detail-item">
                <div class="detail-label">Duration</div>
                <div class="detail-value">{{ $leaseContract->lease_start_date->diffInMonths($leaseContract->lease_end_date) }} months</div>
            </div>
            @endif

        </div>
    </div>
</div>

{{-- ── RENT COMPONENT ────────────────────────────────────────── --}}
<div class="card">
    <div class="card-header">
        <div class="card-header-icon is-danger"><i class="fa-solid fa-coins"></i></div>
        <h3>Rent Component</h3>
    </div>
    <div class="card-body">
        <div class="detail-grid">

            <div class="detail-item">
                <div class="detail-label">Rent / Month</div>
                <div class="detail-value" style="font-family:'Outfit',sans-serif;font-size:18px;font-weight:800;color:var(--text-primary);">
                    @if($leaseContract->rent_per_month !== null)
                        {{ number_format($leaseContract->rent_per_month, 3) }}
                        @if($leaseContract->currency)
                            <span style="font-size:13px;font-weight:600;color:var(--text-muted);margin-left:4px;">{{ $leaseContract->currency }}</span>
                        @endif
                    @else
                        <span class="empty" style="font-size:14px;">Not set</span>
                    @endif
                </div>
            </div>

            <div class="detail-item">
                <div class="detail-label">Invoicing Frequency</div>
                <div class="detail-value {{ !$leaseContract->invoicing_frequency ? 'is-empty' : '' }}">{{ $leaseContract->invoicing_frequency ?: 'Not specified' }}</div>
            </div>

            <div class="detail-item">
                <div class="detail-label">Rent Start</div>
                <div class="detail-value {{ !$leaseContract->rent_start_date ? 'is-empty' : '' }}">{{ $leaseContract->rent_start_date?->format('d M Y') ?? '—' }}</div>
            </div>

            <div class="detail-item">
                <div class="detail-label">Rent End</div>
                <div class="detail-value {{ !$leaseContract->rent_end_date ? 'is-empty' : '' }}">{{ $leaseContract->rent_end_date?->format('d M Y') ?? '—' }}</div>
            </div>

        </div>
    </div>
</div>

{{-- ── SERVICE CHARGE ────────────────────────────────────────── --}}
<div class="card">
    <div class="card-header">
        <div class="card-header-icon is-neutral"><i class="fa-solid fa-screwdriver-wrench"></i></div>
        <h3>Service Charge</h3>
    </div>
    <div class="card-body">
        <div class="detail-grid">

            <div class="detail-item">
                <div class="detail-label">Amount (BD excl. VAT)</div>
                <div class="detail-value" style="font-family:'Outfit',sans-serif;font-size:18px;font-weight:800;">
                    @if($leaseContract->service_amount_bd_excl_vat !== null)
                        {{ number_format($leaseContract->service_amount_bd_excl_vat, 3) }}
                        <span style="font-size:13px;font-weight:600;color:var(--text-muted);margin-left:4px;">BHD</span>
                    @else
                        <span class="empty" style="font-size:14px;">Not set</span>
                    @endif
                </div>
            </div>

            <div class="detail-item">
                <div class="detail-label">Service Frequency</div>
                <div class="detail-value {{ !$leaseContract->service_frequency ? 'is-empty' : '' }}">{{ $leaseContract->service_frequency ?: 'Not specified' }}</div>
            </div>

            <div class="detail-item">
                <div class="detail-label">Service Start</div>
                <div class="detail-value {{ !$leaseContract->service_start_date ? 'is-empty' : '' }}">{{ $leaseContract->service_start_date?->format('d M Y') ?? '—' }}</div>
            </div>

            <div class="detail-item">
                <div class="detail-label">Service End</div>
                <div class="detail-value {{ !$leaseContract->service_end_date ? 'is-empty' : '' }}">{{ $leaseContract->service_end_date?->format('d M Y') ?? '—' }}</div>
            </div>

        </div>
    </div>
</div>

{{-- ── FINANCIAL ─────────────────────────────────────────────── --}}
<div class="card">
    <div class="card-header">
        <div class="card-header-icon"><i class="fa-solid fa-landmark"></i></div>
        <h3>Financial</h3>
    </div>
    <div class="card-body">
        <div class="detail-grid">

            <div class="detail-item">
                <div class="detail-label">Security Deposit</div>
                <div class="detail-value" style="font-family:'Outfit',sans-serif;font-size:18px;font-weight:800;">
                    @if($leaseContract->security_deposit !== null)
                        {{ number_format($leaseContract->security_deposit, 3) }}
                        @if($leaseContract->currency)
                            <span style="font-size:13px;font-weight:600;color:var(--text-muted);margin-left:4px;">{{ $leaseContract->currency }}</span>
                        @endif
                    @else
                        <span class="empty" style="font-size:14px;">Not set</span>
                    @endif
                </div>
            </div>

            <div class="detail-item">
                <div class="detail-label">Rental Income Ledger</div>
                <div class="detail-value {{ !$leaseContract->rental_income_ledger ? 'is-empty' : '' }}">
                    {{ $leaseContract->rental_income_ledger ?: 'Not assigned' }}
                </div>
            </div>

            <div class="detail-item">
                <div class="detail-label">EWA Cap</div>
                <div class="detail-value" style="font-family:'Outfit',sans-serif;font-size:18px;font-weight:800;">
                    @if($leaseContract->ewa_cap)
                        {{ number_format($leaseContract->ewa_cap, 3) }}
                        <span style="font-size:13px;font-weight:600;color:var(--text-muted);margin-left:4px;">BHD / bill</span>
                    @else
                        <span class="empty" style="font-size:14px;">Not set</span>
                    @endif
                </div>
            </div>

            {{-- Sits next to the cap because the two are read together: the
                 cap is what the tenant owes up to, this is the account the
                 bill arrives against. Not an input -- the account belongs to
                 the unit, and a second editable copy here would drift. --}}
            <div class="detail-item">
                <div class="detail-label">EWA Account No.</div>
                {{-- Deliberately quieter than the figures beside it: this is a
                     reference to copy onto a bill, not a quantity to compare.
                     Tabular figures so the digits line up and transcribe
                     cleanly. --}}
                <div class="detail-value" style="font-size:15px;font-weight:600;font-variant-numeric:tabular-nums;letter-spacing:0.03em;">
                    @if($leaseContract->ewa_account_no)
                        {{ $leaseContract->ewa_account_no }}
                    @elseif($leaseContract->propertyUnit)
                        <a href="{{ route('property-units.edit', $leaseContract->propertyUnit) }}"
                           style="font-size:14px;">Add it on the unit</a>
                    @else
                        <span class="empty" style="font-size:14px;">Not set</span>
                    @endif
                </div>
            </div>

            <div class="detail-item">
                <div class="detail-label">VAT</div>
                <div class="detail-value" style="font-family:'Outfit',sans-serif;font-size:18px;font-weight:800;">
                    @if($leaseContract->vat_enabled)
                        {{ number_format($leaseContract->vat_rate, 2) }}<span style="font-size:13px;font-weight:600;color:var(--text-muted);margin-left:4px;">%</span>
                    @else
                        <span class="empty" style="font-size:14px;">Not charged</span>
                    @endif
                </div>
            </div>

        </div>
    </div>
</div>

@endsection
