@extends('layouts.admin')

@php
    $isDeck = $document->kind === 'deck';
    $title = $document->title ?: 'Untitled';
    $formatNames = [
        'pdf' => $isDeck ? 'Slides (PDF)' : 'PDF document', 'pptx' => 'PowerPoint (PPTX)', 'data_csv' => 'Data (CSV)', 'speaker_notes_pdf' => 'Speaker notes (PDF)',
        'speaker_notes_txt' => 'Speaker notes (text)', 'speaker_notes_md' => 'Speaker notes (Markdown)', 'speaker_notes_docx' => 'Speaker notes (Word)',
        'narration_script' => 'Narration script', 'subtitles_srt' => 'Subtitles (SRT)', 'subtitles_vtt' => 'Subtitles (WebVTT)', 'transcript' => 'Transcript', 'package_zip' => 'Complete package (ZIP)',
    ];
    $origins = ['mcp' => 'Assistant', 'web' => 'You, in the browser', 'api' => 'API'];
@endphp

@section('title', $title)
@section('topbar-title', 'AI reports')

@include('genui.partials.styles')

@section('page-title', $title)
@section('page-subtitle', $document->description ?: ($isDeck ? 'Presentation' : 'Report').' made by '.($document->client_name ?: 'an assistant'))
@section('page-back')
    <a href="{{ route('genui.library.index') }}" class="btn btn-outline" aria-label="Back to the library">
        <i class="fa-solid fa-arrow-left"></i><span class="pagehead-back-label"> Back</span>
    </a>
@endsection
@section('page-actions')
    <button type="button" class="btn btn-primary" data-genui-open="{{ $document->id }}" disabled>
        <i class="fa-solid {{ $isDeck ? 'fa-person-chalkboard' : 'fa-up-right-from-square' }}"></i> {{ $isDeck ? 'Open presentation' : 'Open report' }}
    </button>
@endsection

@section('content')

@include('genui.partials.tabs', ['active' => 'library'])

<div class="section-stack">

    @if($document->isArchived())
    <div class="alert alert-warning" role="status" style="display:flex;align-items:center;gap:var(--sp-3);flex-wrap:wrap;">
        <i class="fa-solid fa-trash-can"></i>
        <span style="flex:1;min-width:16rem;">This {{ $isDeck ? 'presentation' : 'report' }} was deleted{{ $document->archived_at ? ' on '.$document->archived_at->format('d M Y') : '' }}. It is kept with all its versions; restore it to put it back in the library.</span>
        <form method="POST" action="{{ route('genui.library.restore', $document) }}">@csrf
            <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-rotate-left"></i> Restore</button>
        </form>
    </div>
    @endif

    <div class="card">
        <div class="card-header">
            <div class="card-header-icon"><i class="fa-solid {{ $isDeck ? 'fa-person-chalkboard' : 'fa-file-lines' }}"></i></div>
            <div class="card-header-text">
                <div class="card-title">About this {{ $isDeck ? 'presentation' : 'report' }}</div>
                <div class="card-subtitle">{{ $document->mode === 'live' ? 'Figures are read from the records each time it opens.' : 'Figures are frozen at the time it was made.' }}</div>
            </div>
        </div>
        <div class="card-body">
            <div class="detail-grid">
                <div class="detail-item"><div class="detail-label">Type</div><div class="detail-value">{{ $isDeck ? 'Presentation' : 'Report' }}</div></div>
                <div class="detail-item"><div class="detail-label">Figures</div><div class="detail-value"><span class="gxa-live {{ $document->mode === 'live' ? 'is-live' : '' }}">{{ $document->mode === 'live' ? 'Live' : 'Snapshot' }}</span></div></div>
                <div class="detail-item"><div class="detail-label">Current version</div><div class="detail-value gxa-num">v{{ $document->current_version }}</div></div>
                <div class="detail-item"><div class="detail-label">Made by</div><div class="detail-value">{{ $document->client_name ?: ($origins[$document->origin] ?? 'Assistant') }}</div></div>
                <div class="detail-item"><div class="detail-label">Created</div><div class="detail-value">{{ $document->created_at?->format('d M Y, H:i') }}</div></div>
                <div class="detail-item"><div class="detail-label">Last changed</div><div class="detail-value">{{ $document->updated_at?->format('d M Y, H:i') }}</div></div>
                <div class="detail-item"><div class="detail-label">Last presented</div><div class="detail-value">{{ $document->last_presented_at?->format('d M Y, H:i') ?? 'Not yet' }}</div></div>
                <div class="detail-item"><div class="detail-label">Open now on</div><div class="detail-value">{{ $showingOn ? implode(', ', $showingOn) : 'No screen' }}</div></div>
            </div>
        </div>
    </div>

    <div class="table-card">
        <div class="card-header">
            <div class="card-header-icon"><i class="fa-solid fa-download"></i></div>
            <div class="card-header-text">
                <div class="card-title">Downloads</div>
                <div class="card-subtitle">Start a download from the open {{ $isDeck ? 'presentation' : 'report' }} (download button), or ask your assistant. Files are kept for {{ (int) config('genui.storage.export_retention_days', 30) }} days.</div>
            </div>
        </div>
        @if($exports->isEmpty())
        <div class="empty-state"><i class="fa-solid fa-file-arrow-down"></i>No downloads made yet.</div>
        @else
        <div class="table-wrap">
            <table>
                <thead><tr><th>File</th><th>Version</th><th>Status</th><th style="text-align:right;">Size</th><th>Made</th><th style="text-align:right;">Actions</th></tr></thead>
                <tbody>
                    @foreach($exports as $e)
                    <tr>
                        <td data-label="File">{{ $formatNames[$e->format] ?? $e->format }}@if($e->language) <span style="color:var(--text-muted)">({{ strtoupper($e->language) }})</span>@endif</td>
                        <td data-label="Version" class="gxa-num">v{{ $e->version }}</td>
                        <td data-label="Status">
                            <span class="status-badge {{ ['done' => 'completed', 'failed' => 'failed', 'expired' => 'expired'][$e->status] ?? 'pending' }}">{{ ['done' => 'Ready', 'failed' => 'Failed', 'expired' => 'Expired', 'running' => 'Preparing', 'queued' => 'Waiting'][$e->status] ?? ucfirst($e->status) }}</span>
                            @if($e->status === 'failed' && $e->error)<div style="font-size:var(--fs-sm);color:var(--text-muted);margin-top:4px;max-width:48ch;">{{ $e->error }}</div>@endif
                        </td>
                        <td data-label="Size" class="gxa-num" style="text-align:right;">{{ $e->bytes ? number_format($e->bytes / 1024, 0).' KB' : '' }}</td>
                        <td data-label="Made" style="font-size:12.5px;color:var(--text-muted);white-space:nowrap;">{{ $e->created_at?->format('d M Y, H:i') }}</td>
                        <td data-label="Actions" style="text-align:right;">
                            @if($e->isDone())
                            <a class="btn btn-outline btn-sm" href="{{ route('genui.exports.download', $e) }}"><i class="fa-solid fa-download"></i> Download</a>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>

    <div class="table-card">
        <div class="card-header">
            <div class="card-header-icon"><i class="fa-solid fa-clock-rotate-left"></i></div>
            <div class="card-header-text">
                <div class="card-title">Versions</div>
                <div class="card-subtitle">Every version is kept. Open one as it was first shown, with the figures from that day, or ask the assistant to restore it.</div>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Version</th><th>What changed</th><th>By</th><th>When</th><th style="text-align:right;">As shown</th></tr></thead>
                <tbody>
                    @foreach($versions as $v)
                    <tr>
                        <td data-label="Version" class="gxa-num">v{{ $v->version }}@if($v->version === $document->current_version) <span class="badge badge-gold" style="margin-inline-start:6px;">Current</span>@endif</td>
                        <td data-label="What changed">{{ $v->change_summary ?: ($v->version === 1 ? 'First version' : 'Updated') }}</td>
                        <td data-label="By">{{ $origins[$v->origin] ?? 'Assistant' }}</td>
                        <td data-label="When" style="font-size:12.5px;color:var(--text-muted);white-space:nowrap;">{{ $v->created_at?->format('d M Y, H:i') }}</td>
                        <td data-label="As shown" style="text-align:right;">
                            @if($snap = $shown->get($v->version))
                            <button type="button" class="btn btn-outline btn-sm" data-genui-open="{{ $document->id }}" data-genui-snapshot="{{ $snap->id }}" disabled
                                    title="Opens v{{ $v->version }} with the figures it showed on {{ $snap->data_as_of->format('d M Y, H:i') }}">
                                <i class="fa-solid fa-clock-rotate-left"></i> {{ $snap->data_as_of->format('d M Y, H:i') }}
                            </button>
                            @else
                            <span style="font-size:12.5px;color:var(--text-muted);">Not shown yet</span>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($versions->hasPages())
        <div class="table-footer">
            <div class="result-count">Showing <strong>{{ $versions->firstItem() }}–{{ $versions->lastItem() }}</strong> of <strong>{{ $versions->total() }}</strong> versions</div>
            {{ $versions->links() }}
        </div>
        @endif
    </div>

    <div style="display:flex;gap:var(--sp-2);flex-wrap:wrap;">
        <form method="POST" action="{{ route('genui.library.duplicate', $document) }}">@csrf
            <button type="submit" class="btn btn-outline"><i class="fa-solid fa-copy"></i> Save a copy</button>
        </form>
        <form method="POST" action="{{ route('genui.library.favorite', $document) }}">@csrf
            <button type="submit" class="btn btn-outline"><i class="fa-{{ $document->is_favorite ? 'solid' : 'regular' }} fa-star"></i> {{ $document->is_favorite ? 'Remove from favourites' : 'Add to favourites' }}</button>
        </form>
        @if(auth()->user()->canDelete() && ! $document->isArchived())
        <form method="POST" action="{{ route('genui.library.destroy', $document) }}" onsubmit="return confirm('Move this {{ $isDeck ? 'presentation' : 'report' }} to Deleted? It is kept with all its versions and can be restored.')" style="margin-inline-start:auto;">
            @csrf @method('DELETE')
            <button type="submit" class="btn btn-danger"><i class="fa-solid fa-trash-can"></i> Delete</button>
        </form>
        @endif
    </div>
</div>

@push('scripts')
<script>
// The viewer is the AI reports runtime; the button waits until it has loaded.
(function () {
    // Every open button: the main one opens the current version; a history button
    // opens that version with the figures it was first shown with.
    const btns = [...document.querySelectorAll('[data-genui-open]')];
    const open = (b) => window.GenUI?.open(b.dataset.genuiOpen, b.dataset.genuiSnapshot ? { snapshot: b.dataset.genuiSnapshot } : {});
    const ready = () => {
        if (!window.GenUI) return false;
        btns.forEach((b) => { b.disabled = false; b.addEventListener('click', () => open(b)); });
        if (new URLSearchParams(location.search).get('open') === '1') open(btns[0]);
        return true;
    };
    if (!ready()) {
        let tries = 0;
        const t = setInterval(() => { if (ready() || ++tries > 40) { clearInterval(t); if (!window.GenUI) btns.forEach((b) => { b.title = 'The report viewer is not available on this server yet.'; }); } }, 150);
    }
})();
</script>
@endpush

@endsection
