@extends('layouts.admin')

@section('title', 'AI reports')
@section('topbar-title', 'AI reports')

@include('genui.partials.styles')

@section('page-title', 'AI reports')
@section('page-subtitle', 'Reports and presentations an assistant made for you from the company records')

@section('content')

@include('genui.partials.tabs', ['active' => 'library'])

@php
    $kinds = ['report' => ['Report', 'fa-file-lines'], 'deck' => ['Presentation', 'fa-person-chalkboard']];
    $deletedView = ($filters['status'] ?? null) === 'deleted';
    $filtered = collect($filters)->except(['page', 'sort', 'dir', 'status'])->filter(fn ($v) => $v !== null && $v !== '' && $v !== false)->isNotEmpty();
@endphp

<div class="table-card">

    <form method="GET" action="{{ route('genui.library.index') }}" novalidate>
        <div class="filter-bar">
            <div class="filter-group" style="flex:1;">
                <label for="f-search">Search</label>
                <input type="search" id="f-search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="120" placeholder="Title or description…">
            </div>
            <div class="filter-group">
                <label for="f-kind">Type</label>
                <select id="f-kind" name="kind" onchange="this.form.submit()">
                    <option value="">All types</option>
                    <option value="report" @selected(($filters['kind'] ?? '') === 'report')>Reports ({{ $counts['report'] ?? 0 }})</option>
                    <option value="deck" @selected(($filters['kind'] ?? '') === 'deck')>Presentations ({{ $counts['deck'] ?? 0 }})</option>
                </select>
            </div>
            <div class="filter-group">
                <label for="f-mode">Figures</label>
                <select id="f-mode" name="mode" onchange="this.form.submit()">
                    <option value="">Live and snapshot</option>
                    <option value="live" @selected(($filters['mode'] ?? '') === 'live')>Live</option>
                    <option value="snapshot" @selected(($filters['mode'] ?? '') === 'snapshot')>Snapshot</option>
                </select>
            </div>
            <div class="filter-group">
                <label for="f-status">Show</label>
                <select id="f-status" name="status" onchange="this.form.submit()">
                    <option value="">In the library</option>
                    <option value="deleted" @selected($deletedView)>Deleted ({{ $deletedCount }})</option>
                </select>
            </div>
            <div class="filter-group">
                <label for="f-sort">Sort by</label>
                <select id="f-sort" name="sort" onchange="this.form.submit()">
                    <option value="updated" @selected(($filters['sort'] ?? 'updated') === 'updated')>Last changed</option>
                    <option value="presented" @selected(($filters['sort'] ?? '') === 'presented')>Last presented</option>
                    <option value="created" @selected(($filters['sort'] ?? '') === 'created')>Created</option>
                    <option value="title" @selected(($filters['sort'] ?? '') === 'title')>Title</option>
                </select>
            </div>
            <div class="filter-group" style="justify-content:flex-end;">
                <label class="form-check" style="margin:0;min-height:var(--h-control);">
                    <input type="checkbox" name="favorite" value="1" @checked(! empty($filters['favorite'])) onchange="this.form.submit()">
                    <span>Favourites only</span>
                </label>
            </div>
            <div class="filter-actions" style="display:flex;gap:8px;">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
                @if($filtered)
                <a href="{{ route('genui.library.index') }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-xmark"></i> Clear</a>
                @endif
            </div>
        </div>
        @if($errors->any())
        <p class="field-error" style="padding:0 var(--sp-5) var(--sp-3);">{{ $errors->first() }}</p>
        @endif
    </form>

    @if($documents->isEmpty())
        @if($deletedView && ! $filtered)
        <div class="empty-state"><i class="fa-solid fa-trash-can"></i>Nothing deleted. A deleted report or presentation is kept here, with all its versions, and can be restored.</div>
        @elseif($filtered)
        <div class="empty-state"><i class="fa-solid fa-filter"></i>Nothing matches these filters. Clear them to see everything.</div>
        @else
        <div class="empty-state">
            <i class="fa-solid fa-person-chalkboard"></i>
            Nothing here yet. Ask your assistant for a report or a presentation; it appears here as soon as it is shown to you.
            <div style="margin-top:var(--sp-4);"><a href="{{ route('genui.connections.index') }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-plug"></i> Connect an assistant</a></div>
        </div>
        @endif
    @else
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Title</th>
                    <th>Type</th>
                    <th>Figures</th>
                    <th style="text-align:right;">Version</th>
                    <th>{{ $deletedView ? 'Deleted' : 'Last changed' }}</th>
                    <th style="text-align:right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach($documents as $doc)
                <tr data-href="{{ route('genui.library.show', $doc) }}" style="cursor:pointer">
                    <td data-label="Title">
                        <div class="gxa-title-cell">
                            <strong>{{ $doc->title ?: 'Untitled' }}@if($doc->is_favorite)<i class="fa-solid fa-star gxa-fav" aria-label="Favourite"></i>@endif</strong>
                            @if($doc->description)<span>{{ $doc->description }}</span>@endif
                        </div>
                    </td>
                    <td data-label="Type"><span class="gxa-kind"><i class="fa-solid {{ $kinds[$doc->kind][1] ?? 'fa-file' }}"></i>{{ $kinds[$doc->kind][0] ?? ucfirst($doc->kind) }}</span></td>
                    <td data-label="Figures"><span class="gxa-live {{ $doc->mode === 'live' ? 'is-live' : '' }}">{{ $doc->mode === 'live' ? 'Live' : 'Snapshot' }}</span></td>
                    <td data-label="Version" class="gxa-num" style="text-align:right;">v{{ $doc->current_version }}</td>
                    @php $when = $deletedView ? ($doc->archived_at ?? $doc->updated_at) : $doc->updated_at; @endphp
                    <td data-label="{{ $deletedView ? 'Deleted' : 'Last changed' }}" style="font-size:12.5px;color:var(--text-muted);white-space:nowrap;" title="{{ $when?->format('d M Y H:i') }}">{{ $when?->diffForHumans() }}</td>
                    <td data-label="Actions" onclick="event.stopPropagation()">
                        @if($deletedView)
                        @include('partials.row-actions', ['label' => 'Actions for '.($doc->title ?: 'this document'), 'items' => [
                            ['label' => 'Restore to the library', 'icon' => 'fa-rotate-left', 'action' => route('genui.library.restore', $doc), 'method' => 'POST'],
                            ['label' => $doc->kind === 'deck' ? 'Open presentation' : 'Open report', 'icon' => 'fa-up-right-from-square', 'url' => route('genui.library.view', $doc), 'target' => 'genui-'.$doc->id],
                        ]])
                        @else
                        @include('partials.row-actions', ['label' => 'Actions for '.($doc->title ?: 'this document'), 'items' => [
                            ['label' => $doc->kind === 'deck' ? 'Open presentation' : 'Open report', 'icon' => 'fa-up-right-from-square', 'url' => route('genui.library.view', $doc), 'target' => 'genui-'.$doc->id],
                            ['label' => $doc->is_favorite ? 'Remove from favourites' : 'Add to favourites', 'icon' => 'fa-star', 'action' => route('genui.library.favorite', $doc), 'method' => 'POST'],
                            ['label' => 'Save a copy', 'icon' => 'fa-copy', 'action' => route('genui.library.duplicate', $doc), 'method' => 'POST'],
                            ...(auth()->user()->canDelete() ? [
                                ['sep' => true],
                                ['label' => 'Delete', 'icon' => 'fa-trash-can', 'tone' => 'danger', 'action' => route('genui.library.destroy', $doc), 'method' => 'DELETE',
                                 'confirm' => 'Move "'.($doc->title ?: 'Untitled').'" to Deleted? It is kept with all its versions and can be restored.'],
                            ] : []),
                        ]])
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="table-footer">
        <div class="result-count">
            Showing <strong>{{ $documents->firstItem() ?? 0 }}–{{ $documents->lastItem() ?? 0 }}</strong>
            of <strong>{{ number_format($documents->total()) }}</strong>
        </div>
        {{ $documents->links() }}
    </div>
    @endif
</div>

@endsection
