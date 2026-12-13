@extends('layouts.admin')

@section('title', 'AI report settings')
@section('topbar-title', 'AI reports')

@include('genui.partials.styles')

@section('page-title', 'AI reports')
@section('page-subtitle', 'Who may use AI reports, what assistants may do, and limits')

@section('content')

@include('genui.partials.tabs', ['active' => 'settings'])

@php
    $flags = [
        'enabled' => ['AI reports are on', 'The library, the report viewer and assistant connections. Off hides everything except this page.'],
        'mcp_enabled' => ['Assistants may connect', 'Off refuses every assistant immediately, whatever keys people hold.'],
        'presentations_enabled' => ['Presentations', 'Assistants may make slide presentations as well as reports.'],
        'narration_enabled' => ['Narration', 'Narration scripts and subtitles for presentations. Spoken audio also needs a voice engine on the server.'],
        'audit_enabled' => ['Keep an activity log', 'Every assistant call and download is recorded. Refusals and errors are always recorded.'],
    ];
    $limits = [
        'max_components' => ['Most views in one report', 5, 200],
        'max_slides' => ['Most slides in one presentation', 1, 200],
        'concurrent_jobs_per_user' => ['Downloads one person can prepare at once', 1, 10],
        'export_retention_days' => ['Keep downloads for (days)', 1, 365],
    ];
    $formatNames = [
        'pdf' => 'PDF (reports and slides)', 'print_preview' => 'Print preview', 'data_csv' => 'Data (CSV)', 'pptx' => 'PowerPoint',
        'narrated_pptx' => 'Narrated PowerPoint', 'speaker_notes_txt' => 'Speaker notes (text)', 'speaker_notes_md' => 'Speaker notes (Markdown)',
        'speaker_notes_docx' => 'Speaker notes (Word)', 'speaker_notes_pdf' => 'Speaker notes (PDF)', 'narration_script' => 'Narration script',
        'audio_mp3' => 'Narration audio (MP3)', 'audio_wav' => 'Narration audio (WAV)', 'subtitles_srt' => 'Subtitles (SRT)',
        'subtitles_vtt' => 'Subtitles (WebVTT)', 'transcript' => 'Transcript', 'package_zip' => 'Complete package (ZIP)', 'video_mp4' => 'Video (MP4)',
    ];
    $allowed = old('allowed_roles', $settings['allowed_roles'] ?? []);
@endphp

<form method="POST" action="{{ route('genui.settings.update') }}" novalidate id="gx-settings-form">
    @csrf
    @method('PUT')

    <div class="section-stack">
        <div class="card">
            <div class="card-header">
                <div class="card-header-icon"><i class="fa-solid fa-toggle-on"></i></div>
                <div class="card-header-text">
                    <div class="card-title">Switches</div>
                    <div class="card-subtitle">Take effect immediately for everyone</div>
                </div>
            </div>
            <div class="card-body">
                <div class="gxa-settings-flags">
                    @foreach($flags as $key => [$label, $help])
                    <div class="gxa-flag">
                        <input type="checkbox" id="f-{{ $key }}" name="{{ $key }}" value="1" @checked(old($key, $settings[$key] ?? false))>
                        <label for="f-{{ $key }}">{{ $label }}</label>
                        <p>{{ $help }}</p>
                    </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div class="card-header-icon"><i class="fa-solid fa-user-lock"></i></div>
                <div class="card-header-text">
                    <div class="card-title">Who may use AI reports</div>
                    <div class="card-subtitle">An assistant only ever sees what its person's role can see, so these roles stay within their own data</div>
                </div>
            </div>
            <div class="card-body">
                <div class="gxa-settings-flags" role="group" aria-labelledby="roles-legend">
                    <span id="roles-legend" class="sr-only">Roles</span>
                    @foreach($roles as $r)
                    <div class="gxa-flag">
                        <input type="checkbox" id="r-{{ $r['key'] }}" name="allowed_roles[]" value="{{ $r['key'] }}" @checked(in_array($r['key'], (array) $allowed, true))>
                        <label for="r-{{ $r['key'] }}">{{ $r['label'] }}</label>
                    </div>
                    @endforeach
                </div>
                @error('allowed_roles')<p class="field-error">{{ $message }}</p>@enderror
                @error('allowed_roles.*')<p class="field-error">{{ $message }}</p>@enderror
                <p class="field-error" data-client-error="roles" hidden>Choose at least one role that may use AI reports.</p>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div class="card-header-icon"><i class="fa-solid fa-gauge"></i></div>
                <div class="card-header-text">
                    <div class="card-title">Limits</div>
                    <div class="card-subtitle">Keep reports readable and the server responsive</div>
                </div>
            </div>
            <div class="card-body">
                <div class="form-grid cols-2">
                    @foreach($limits as $key => [$label, $min, $max])
                    <div class="form-group">
                        <label class="form-label" for="l-{{ $key }}">{{ $label }} <span class="req" aria-hidden="true">*</span></label>
                        <input type="number" id="l-{{ $key }}" name="{{ $key }}" required min="{{ $min }}" max="{{ $max }}" step="1"
                               class="form-control {{ $errors->has($key) ? 'is-invalid' : '' }}" value="{{ old($key, $settings[$key] ?? '') }}">
                        <p class="field-help">Between {{ $min }} and {{ $max }}.</p>
                        @error($key)<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div class="card-header-icon"><i class="fa-solid fa-server"></i></div>
                <div class="card-header-text">
                    <div class="card-title">What this server can produce</div>
                    <div class="card-subtitle">Checked on the server just now. Assistants are only offered what is available.</div>
                </div>
            </div>
            <div class="card-body">
                <ul class="gxa-formats">
                    @foreach($formats as $key => $f)
                    <li class="{{ $f['available'] ? 'is-on' : 'is-off' }}">
                        <i class="fa-solid {{ $f['available'] ? 'fa-circle-check' : 'fa-circle-minus' }}" aria-hidden="true"></i>
                        <span>{{ $formatNames[$key] ?? $key }}<span class="sr-only">: {{ $f['available'] ? 'available' : 'not available' }}</span>
                            @if(! $f['available'] && ! empty($f['reason']))<small>{{ $f['reason'] }}</small>@endif
                        </span>
                    </li>
                    @endforeach
                </ul>
            </div>
        </div>

        <div>
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save settings</button>
        </div>
    </div>
</form>

@push('scripts')
<script>
// Mirrors UpdateGenUISettingsRequest: at least one role, limits inside their range.
(function () {
    const form = document.getElementById('gx-settings-form');
    form?.addEventListener('submit', (e) => {
        let first = null;
        const roles = form.querySelectorAll('input[name="allowed_roles[]"]:checked').length > 0;
        form.querySelector('[data-client-error="roles"]').hidden = roles;
        if (!roles) first = form.querySelector('input[name="allowed_roles[]"]');
        form.querySelectorAll('input[type="number"]').forEach((n) => {
            const ok = n.checkValidity();
            n.classList.toggle('is-invalid', !ok);
            if (!ok && !first) first = n;
        });
        if (first) { e.preventDefault(); first.focus(); first.reportValidity?.(); }
    });
})();
</script>
@endpush

@endsection
