@php
    $isDeck = $document->kind === 'deck';
    $title = $document->title ?: 'Untitled';
    $branding = \App\Models\BrandingSetting::current();
    $css = fn (string $path) => asset($path).'?v='.(@filemtime(public_path($path)) ?: 0);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <title>{{ $title }} — {{ $branding->displaySiteName() }}</title>
    <link rel="icon" type="image/png" href="{{ $branding->faviconUrl() ?: asset('icons/favicon-32.png') }}">
    <script>
        (function () {
            // Same before-paint theme as the app, so the tab does not flash.
            var saved = localStorage.getItem('p7-theme');
            document.documentElement.setAttribute('data-theme', saved || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'));
        })();
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="{{ $css('css/app-core.css') }}">
    {{-- The report this tab shows; the GenUI runtime reads it and renders the report here. --}}
    <meta name="genui-page" content="{{ $document->id }}" data-title="{{ $title }}"
          @if($version) data-version="{{ $version }}" @endif
          @if($snapshot) data-snapshot="{{ $snapshot }}" @endif
          @if($view) data-view="{{ $view }}" @endif>
    {{ app(\App\GenUI\Support\Frontend::class)->tags(auth()->user()) }}
    <style>
        body.gx-page-body { display: block; min-height: 100vh; margin: 0; background: var(--page-canvas); color: var(--text-primary); font-family: var(--font-body); }
        .gx-page-loading {
            min-height: 100vh; display: grid; place-content: center; justify-items: center; gap: var(--sp-3);
            padding: var(--sp-6); text-align: center; color: var(--text-secondary); font-size: var(--fs-sm);
        }
        .gx-page-loading > i { font-size: 22px; color: var(--accent-strong); }
        .gx-page-loading p { margin: 0; max-width: 42ch; }
        .gx-page-loading a { color: var(--text-primary); font-weight: 500; }
    </style>
</head>
<body class="gx-page-body">
    <div class="gx-page-loading" role="status" aria-live="polite">
        @if($enabled)
            <i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>
            <p>Opening “{{ $title }}”…</p>
            <noscript><p>This {{ $isDeck ? 'presentation' : 'report' }} needs JavaScript to be shown.</p></noscript>
        @else
            <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
            <p>The report viewer is not available on this server yet.</p>
            <p><a href="{{ route('genui.library.show', $document) }}">See this {{ $isDeck ? 'presentation' : 'report' }} in the library</a></p>
        @endif
    </div>
</body>
</html>
