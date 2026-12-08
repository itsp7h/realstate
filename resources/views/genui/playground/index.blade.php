@extends('layouts.admin')

@section('title', 'Playground · AI reports')
@section('topbar-title', 'AI reports')

@include('genui.partials.styles')
@include('genui.playground.styles')

@section('page-title', 'AI reports')
@section('page-subtitle', 'Try a report or presentation definition before an assistant uses it')

@section('content')

@include('genui.partials.tabs', ['active' => 'playground'])

@php
    $reports = array_filter($samples, fn ($s) => $s['kind'] === 'report');
    $decks = array_filter($samples, fn ($s) => $s['kind'] === 'deck');
    $catalogFiltered = collect($filters)->only(['search', 'category', 'context'])->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
    $here = fn (array $extra) => route('genui.playground.index', array_filter(collect($filters)->only(['search', 'category', 'context', 'page'])->all() + $extra, fn ($v) => $v !== null && $v !== ''));
@endphp

@if($errors->has('definition'))
<div class="alert alert-danger" role="alert"><i class="fa-solid fa-circle-exclamation"></i> {{ $errors->first('definition') }}</div>
@endif

{{-- 1. Pick a starting point --}}
<section class="gxp-samples" aria-labelledby="gxp-samples-h">
    <div class="gxp-samples-intro">
        <h2 id="gxp-samples-h">Start from a sample</h2>
        <p>Each one is built differently. The four presentations use the same monthly figures for four audiences.</p>
    </div>
    @foreach(['Reports' => $reports, 'Presentations' => $decks] as $group => $items)
    <div class="gxp-sample-group">
        <h3>{{ $group }}</h3>
        <ul>
            @foreach($items as $s)
            <li>
                <a href="{{ $here(['sample' => $s['key']]) }}#editor" class="gxp-sample {{ $sampleKey === $s['key'] ? 'is-current' : '' }}" @if($sampleKey === $s['key']) aria-current="true" @endif
                   data-sample="{{ $s['key'] }}">
                    <span class="gxp-sample-title">{{ $s['title'] }}@if($s['language'] === 'ar') <span class="gxp-lang" lang="ar">عربي</span>@endif</span>
                    <span class="gxp-sample-desc">{{ $s['description'] }}</span>
                </a>
            </li>
            @endforeach
        </ul>
    </div>
    @endforeach
</section>

{{-- 2. Edit + preview --}}
<div class="gxp-bench" id="editor">
    <form class="gxp-editor" method="POST" action="{{ route('genui.playground.store') }}" data-gxp-form novalidate
          data-preview-url="{{ route('genui.playground.preview') }}">
        @csrf
        <div class="gxp-editor-head">
            <label for="gxp-definition">Definition <span class="gxp-muted">(JSON)</span></label>
            <span class="gxp-muted gxp-size" data-gxp-size aria-live="polite"></span>
        </div>
        <textarea id="gxp-definition" name="definition" class="gxp-code" spellcheck="false" autocomplete="off" autocapitalize="off"
                  required maxlength="{{ $maxBytes }}" aria-describedby="gxp-definition-help gxp-definition-error"
                  placeholder='{ "schema_version": "1.0", "kind": "report", "meta": { "title": "…" }, … }'>{{ old('definition', $initial ? json_encode($initial, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '') }}</textarea>
        <p id="gxp-definition-error" class="field-error" data-client-error hidden></p>
        <p id="gxp-definition-help" class="gxp-help">Checked by the same rules an assistant's definitions go through. Press <kbd>Ctrl</kbd> + <kbd>Enter</kbd> to check and preview.</p>
        <div class="gxp-actions">
            <button type="button" class="btn btn-primary btn-sm" data-gxp-run><i class="fa-solid fa-play"></i> Check and preview</button>
            <button type="button" class="btn btn-outline btn-sm" data-gxp-format><i class="fa-solid fa-align-left"></i> Format</button>
            <button type="submit" class="btn btn-outline btn-sm gxp-save" data-gxp-save disabled title="Check the definition first"><i class="fa-solid fa-floppy-disk"></i> Save to library</button>
        </div>
        <section class="gxp-diag" aria-labelledby="gxp-diag-h" data-gxp-diag hidden>
            <h3 id="gxp-diag-h">Problems</h3>
            <ol data-gxp-diag-list></ol>
        </section>
    </form>

    <section class="gxp-preview" aria-label="Preview">
        <div class="gxp-verdict" data-gxp-verdict data-state="idle" role="status" aria-live="polite">
            <p class="gxp-verdict-line" data-gxp-verdict-line>Load a sample or paste a definition, then check it.</p>
            <p class="gxp-verdict-meta" data-gxp-verdict-meta>Previews use invented figures marked as synthetic. No company records are read.</p>
        </div>
        <div class="gxp-toolbar" role="toolbar" aria-label="Preview options">
            <div class="gxp-seg" role="group" aria-label="Theme">
                <button type="button" data-gxp-theme="light" aria-pressed="true"><i class="fa-solid fa-sun"></i> Light</button>
                <button type="button" data-gxp-theme="dark" aria-pressed="false"><i class="fa-solid fa-moon"></i> Dark</button>
            </div>
            <div class="gxp-seg" role="group" aria-label="Language">
                <button type="button" data-gxp-lang="" aria-pressed="true">As written</button>
                <button type="button" data-gxp-lang="en" aria-pressed="false">English</button>
                <button type="button" data-gxp-lang="ar" aria-pressed="false" lang="ar">عربي</button>
            </div>
            <div class="gxp-seg" role="group" aria-label="Width" data-gxp-report-only>
                <button type="button" data-gxp-width="" aria-pressed="true"><i class="fa-solid fa-desktop"></i> Full</button>
                <button type="button" data-gxp-width="820" aria-pressed="false"><i class="fa-solid fa-tablet-screen-button"></i> Tablet</button>
                <button type="button" data-gxp-width="390" aria-pressed="false"><i class="fa-solid fa-mobile-screen"></i> Phone</button>
                <button type="button" data-gxp-width="a4" aria-pressed="false"><i class="fa-solid fa-file"></i> A4</button>
            </div>
            <button type="button" class="gxp-tool" data-gxp-replay disabled><i class="fa-solid fa-rotate-right"></i> Replay animation</button>
        </div>
        <div class="gxp-stage" data-gxp-stage>
            <div class="gxp-empty">
                <i class="fa-solid fa-flask" aria-hidden="true"></i>
                @if($assetsBuilt)
                <p>The preview appears here.</p>
                @else
                <p>The preview needs the front-end build. Run <code>npm run build</code>, then reload this page.</p>
                @endif
            </div>
        </div>
    </section>
</div>

{{-- 3. Component catalog --}}
<div class="table-card gxp-catalog" id="catalog">
    <div class="gxp-catalog-head">
        <h2>Components</h2>
        <p class="gxp-muted">{{ $total }} components an assistant can use. Choose one to see what it accepts.</p>
    </div>
    <form method="GET" action="{{ route('genui.playground.index') }}#catalog" novalidate data-gxp-filters>
        <div class="filter-bar">
            <div class="filter-group" style="flex:1;">
                <label for="c-search">Search</label>
                <input type="search" id="c-search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="80" placeholder="Name or purpose, e.g. funnel, aging">
            </div>
            <div class="filter-group">
                <label for="c-category">Category</label>
                <select id="c-category" name="category" onchange="this.form.submit()">
                    <option value="">All categories</option>
                    @foreach($categories as $c)
                    <option value="{{ $c }}" @selected(($filters['category'] ?? '') === $c)>{{ ucfirst($c) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-group">
                <label for="c-context">Used in</label>
                <select id="c-context" name="context" onchange="this.form.submit()">
                    <option value="">Reports and slides</option>
                    <option value="report" @selected(($filters['context'] ?? '') === 'report')>Reports</option>
                    <option value="slide" @selected(($filters['context'] ?? '') === 'slide')>Slides</option>
                </select>
            </div>
            <div class="filter-actions" style="display:flex;gap:8px;">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
                @if($catalogFiltered)
                <a href="{{ route('genui.playground.index') }}#catalog" class="btn btn-outline btn-sm"><i class="fa-solid fa-xmark"></i> Clear</a>
                @endif
            </div>
        </div>
        @if($errors->hasAny(['search', 'category', 'context', 'component', 'sample', 'page']))
        <p class="field-error" style="padding:0 var(--sp-5) var(--sp-3);">{{ $errors->first() }}</p>
        @endif
    </form>

    <div class="gxp-catalog-body {{ $component ? 'has-detail' : '' }}">
        @if($catalog->isEmpty())
        <div class="empty-state"><i class="fa-solid fa-filter"></i>No component matches. Try a shorter word or clear the filters.</div>
        @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr><th>Component</th><th>Category</th><th>Used in</th><th>Data</th><th>In samples</th></tr>
                </thead>
                <tbody>
                    @foreach($catalog as $spec)
                    <tr data-href="{{ $here(['component' => $spec->type]) }}#catalog" style="cursor:pointer" class="{{ $component?->type === $spec->type ? 'is-selected' : '' }}"
                        @if($component?->type === $spec->type) aria-current="true" @endif>
                        <td data-label="Component">
                            <div class="gxa-title-cell">
                                <strong>{{ $spec->label }}</strong>
                                <span><code class="gxp-type">{{ $spec->type }}</code> {{ $spec->description }}</span>
                            </div>
                        </td>
                        <td data-label="Category" style="white-space:nowrap;">{{ ucfirst($spec->category) }}</td>
                        <td data-label="Used in" style="white-space:nowrap;">{{ implode(', ', array_map(fn ($c) => $c === 'slide' ? 'Slides' : 'Reports', $spec->contexts)) }}</td>
                        <td data-label="Data" style="white-space:nowrap;">{{ ['required' => 'Needs data', 'optional' => 'Optional', 'none' => 'None'][$spec->binding] ?? $spec->binding }}</td>
                        <td data-label="In samples" class="gxa-num">{{ count($usage[$spec->type] ?? []) ?: '—' }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif

        @if($component)
        <aside class="gxp-spec" aria-labelledby="gxp-spec-h">
            <div class="gxp-spec-head">
                <div>
                    <h3 id="gxp-spec-h">{{ $component->label }}</h3>
                    <code class="gxp-type">{{ $component->type }}</code>
                </div>
                <a href="{{ $here([]) }}#catalog" class="gxp-close" aria-label="Close component details"><i class="fa-solid fa-xmark"></i></a>
            </div>
            <p>{{ $component->description }}</p>
            @if($component->useWhen)<p class="gxp-muted"><strong>Use when:</strong> {{ $component->useWhen }}</p>@endif
            @if(! empty($componentDetail['data_roles']) && (array) $componentDetail['data_roles'])
            <h4>Columns it reads</h4>
            <dl class="gxp-props">
                @foreach((array) $componentDetail['data_roles'] as $prop => $what)
                <dt><code>{{ $prop }}</code></dt><dd>{{ $what }}</dd>
                @endforeach
            </dl>
            @endif
            @php($props = $componentDetail['props_schema']['properties'] ?? [])
            @if($props)
            <h4>Settings</h4>
            <dl class="gxp-props">
                @foreach($props as $name => $p)
                <dt><code>{{ $name }}</code>@if(in_array($name, $componentDetail['props_schema']['required'] ?? [], true))<span class="gxp-req">required</span>@endif</dt>
                <dd>{{ $p['description'] ?? '' }}@if(isset($p['enum']))<span class="gxp-enum">{{ implode(', ', array_slice($p['enum'], 0, 12)) }}{{ count($p['enum']) > 12 ? ', …' : '' }}</span>@endif</dd>
                @endforeach
            </dl>
            @endif
            @if(! empty($usage[$component->type]))
            <h4>See it in</h4>
            <ul class="gxp-uses">
                @foreach($usage[$component->type] as $key)
                <li><a href="{{ $here(['sample' => $key]) }}#editor">{{ $samples[$key]['title'] }}</a></li>
                @endforeach
            </ul>
            @else
            <p class="gxp-muted">No sample uses this yet. Add it to a definition above to preview it.</p>
            @endif
        </aside>
        @endif
    </div>

    @if($catalog->isNotEmpty())
    <div class="table-footer">
        <div class="result-count">Showing <strong>{{ $catalog->firstItem() }}–{{ $catalog->lastItem() }}</strong> of <strong>{{ $catalog->total() }}</strong></div>
        {{ $catalog->links() }}
    </div>
    @endif
</div>

@endsection

@push('scripts')
{{ app(\App\GenUI\Support\Frontend::class)->entryTags('resources/js/genui/playground.js') }}
@endpush
