@extends('layouts.admin')

@section('title', 'Screens')
@section('topbar-title', 'AI reports')

@include('genui.partials.styles')

@section('page-title', 'AI reports')
@section('page-subtitle', 'Browser tabs where an assistant can show you its work')

@section('content')

@include('genui.partials.tabs', ['active' => 'displays'])

<div class="table-card">
    <div class="card-header">
        <div class="card-header-icon"><i class="fa-solid fa-display"></i></div>
        <div class="card-header-text">
            <div class="card-title">Your screens</div>
            <div class="card-subtitle">Every tab of this application you have open is a screen. The assistant shows reports on the most recent one unless you name another. Seen in the last 7 days.</div>
        </div>
    </div>
    @if($displays->isEmpty())
    <div class="empty-state"><i class="fa-solid fa-display"></i>No screens yet. This tab becomes one as soon as the report viewer starts.</div>
    @else
    <div class="table-wrap">
        <table>
            <thead><tr><th>Screen</th><th>Status</th><th>Showing</th><th style="text-align:right;">Size</th><th>Last seen</th></tr></thead>
            <tbody>
                @foreach($displays as $d)
                @php($showing = collect($d->context['presentations'] ?? [])->pluck('document_id')->map(fn ($id) => $titles[$id] ?? null)->filter()->implode(', '))
                <tr>
                    <td data-label="Screen" style="font-weight:600;">{{ $d->name }}@if($d->is_default) <span class="badge badge-gold" style="margin-inline-start:6px;">Default</span>@endif
                        @if($d->device)<div style="font-size:var(--fs-sm);font-weight:400;color:var(--text-muted);">{{ $d->device }}</div>@endif
                    </td>
                    <td data-label="Status"><span class="gxa-live {{ $d->isOnline() ? 'is-live' : '' }}">{{ $d->isOnline() ? 'Open now' : 'Closed' }}</span></td>
                    <td data-label="Showing">{{ $showing ?: 'Nothing' }}</td>
                    <td data-label="Size" class="gxa-num" style="text-align:right;">{{ $d->viewport_w ? $d->viewport_w.' × '.$d->viewport_h : '' }}</td>
                    <td data-label="Last seen" style="font-size:12.5px;color:var(--text-muted);white-space:nowrap;">{{ $d->last_seen_at?->diffForHumans() }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</div>

@endsection
