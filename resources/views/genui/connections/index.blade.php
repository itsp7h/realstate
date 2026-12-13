@extends('layouts.admin')

@section('title', 'Assistants')
@section('topbar-title', 'AI reports')

@include('genui.partials.styles')

@section('page-title', 'AI reports')
@section('page-subtitle', 'Connect an AI assistant so it can read the records you can read and show you reports')

@section('content')

@include('genui.partials.tabs', ['active' => 'connections'])

@php
    $lifeLabels = [30 => '30 days', 90 => '90 days', 365 => 'One year'];
@endphp

<div class="section-stack">

    <section class="gxa-connect" aria-labelledby="gxa-connect-title">
        @if($newToken)
            <h2 id="gxa-connect-title">“{{ $newToken['name'] }}” is ready to connect</h2>
            <p>Paste these two values into your assistant's connector settings (an MCP server using HTTP). The assistant then works as you: it sees exactly the records you can see, and nothing else.</p>
            <dl>
                <dt>Server address</dt>
                <dd><code class="gxa-secret" id="gx-endpoint">{{ $endpoint }}</code><button type="button" class="gxa-copy" data-copy="#gx-endpoint">Copy</button></dd>
                <dt>Access key</dt>
                <dd><code class="gxa-secret is-token" id="gx-token">{{ $newToken['plain'] }}</code><button type="button" class="gxa-copy" data-copy="#gx-token">Copy</button></dd>
            </dl>
            <p class="gxa-once"><i class="fa-solid fa-eye-slash"></i> This key is shown only now. Copy it before leaving the page; if it is lost, disconnect it below and make a new one.</p>
        @else
            <h2 id="gxa-connect-title">Connect an assistant</h2>
            <p>An assistant such as Claude can build reports and presentations from the company records and show them here, in this browser, while you talk to it.</p>
            <ol class="gxa-connect-steps">
                <li>In Claude, add a custom connector and paste the server address below.</li>
                <li>Sign in here when Claude asks you to, and choose Allow access.</li>
                <li>Keep this application open in a tab: that tab is where the assistant shows its work.</li>
            </ol>
            <dl>
                <dt>Server address</dt>
                <dd><code class="gxa-secret" id="gx-endpoint">{{ $endpoint }}</code><button type="button" class="gxa-copy" data-copy="#gx-endpoint">Copy</button></dd>
            </dl>
        @endif
    </section>

    <div class="table-card">
        <div class="card-header">
            <div class="card-header-icon"><i class="fa-solid fa-link"></i></div>
            <div class="card-header-text">
                <div class="card-title">Connected apps</div>
                <div class="card-subtitle">Apps you allowed by signing in. Disconnecting takes effect immediately</div>
            </div>
        </div>
        @if($apps->isEmpty())
        <div class="empty-state"><i class="fa-solid fa-link"></i>No app is connected by sign-in. Add the server address above to Claude to connect one.</div>
        @else
        <div class="table-wrap">
            <table>
                <thead><tr><th>App</th><th>Connected</th><th>Last renewed</th><th style="text-align:right;">Actions</th></tr></thead>
                <tbody>
                    @foreach($apps as $app)
                    <tr>
                        <td data-label="App"><div class="gxa-title-cell"><strong>{{ $app->name }}</strong>@if($app->return_host)<span>Returns to {{ $app->return_host }}</span>@endif</div></td>
                        <td data-label="Connected" style="font-size:12.5px;color:var(--text-muted);white-space:nowrap;">{{ $app->connected_at->format('d M Y') }}</td>
                        <td data-label="Last renewed" style="font-size:12.5px;color:var(--text-muted);white-space:nowrap;">{{ $app->renewed_at->diffForHumans() }}</td>
                        <td data-label="Actions" style="text-align:right;">
                            <form method="POST" action="{{ route('genui.connections.apps.revoke', $app->client_id) }}" onsubmit="return confirm(@js('Disconnect '.$app->name.'? It stops working immediately, and you would have to allow it again to reconnect.'))">
                                @csrf
                                <button type="submit" class="btn btn-outline btn-sm"><i class="fa-solid fa-link-slash"></i> Disconnect</button>
                            </form>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>

    <div class="card">
        <div class="card-header">
            <div class="card-header-icon"><i class="fa-solid fa-key"></i></div>
            <div class="card-header-text">
                <div class="card-title">New access key</div>
                <div class="card-subtitle">For tools that send a key instead of signing in, such as Claude Code. Make one per tool or device</div>
            </div>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('genui.connections.store') }}" class="needs-validation" novalidate id="gx-token-form">
                @csrf
                <div class="form-grid cols-2">
                    <div class="form-group">
                        <label class="form-label" for="name">Name <span class="req" aria-hidden="true">*</span></label>
                        <input type="text" id="name" name="name" required minlength="2" maxlength="60"
                               class="form-control {{ $errors->has('name') ? 'is-invalid' : '' }}"
                               value="{{ old('name') }}" placeholder="e.g. Claude on my laptop" autocomplete="off">
                        <p class="field-help">Shown in the list below and in the activity log.</p>
                        @error('name')<p class="field-error">{{ $message }}</p>@enderror
                        <p class="field-error" data-client-error="name" hidden>Name the connection (2 to 60 characters).</p>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="expires_in_days">Lasts for <span class="req" aria-hidden="true">*</span></label>
                        <select id="expires_in_days" name="expires_in_days" required class="form-control {{ $errors->has('expires_in_days') ? 'is-invalid' : '' }}">
                            @foreach($lifetimes as $days)
                            <option value="{{ $days }}" @selected((int) old('expires_in_days', 90) === $days)>{{ $lifeLabels[$days] ?? $days.' days' }}</option>
                            @endforeach
                        </select>
                        <p class="field-help">After this the assistant must be reconnected with a new key.</p>
                        @error('expires_in_days')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div style="margin-top:var(--sp-4);">
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-plug"></i> Create access key</button>
                </div>
            </form>
        </div>
    </div>

    <div class="table-card">
        <div class="card-header">
            <div class="card-header-icon"><i class="fa-solid fa-plug"></i></div>
            <div class="card-header-text">
                <div class="card-title">Your access keys</div>
                <div class="card-subtitle">Disconnecting takes effect immediately</div>
            </div>
        </div>
        @if($tokens->isEmpty())
        <div class="empty-state"><i class="fa-solid fa-plug"></i>You haven't made an access key.</div>
        @else
        <div class="table-wrap">
            <table>
                <thead><tr><th>Name</th><th>Key starts</th><th>Last used</th><th>Expires</th><th>Status</th><th style="text-align:right;">Actions</th></tr></thead>
                <tbody>
                    @foreach($tokens as $t)
                    @php($active = $t->isActive())
                    <tr>
                        <td data-label="Name" style="font-weight:600;">{{ $t->name }}</td>
                        <td data-label="Key starts"><code style="font-size:12px;color:var(--text-secondary);">{{ $t->prefix }}…</code></td>
                        <td data-label="Last used" style="font-size:12.5px;color:var(--text-muted);white-space:nowrap;">{{ $t->last_used_at?->diffForHumans() ?? 'Never' }}</td>
                        <td data-label="Expires" style="font-size:12.5px;color:var(--text-muted);white-space:nowrap;">{{ $t->expires_at?->format('d M Y') ?? 'Never' }}</td>
                        <td data-label="Status">
                            @if($t->revoked_at)<span class="status-badge cancelled">Disconnected</span>
                            @elseif(! $active)<span class="status-badge expired">Expired</span>
                            @else<span class="status-badge active">Connected</span>@endif
                        </td>
                        <td data-label="Actions" style="text-align:right;">
                            @if($active)
                            <form method="POST" action="{{ route('genui.connections.revoke', $t) }}" onsubmit="return confirm('Disconnect “{{ addslashes($t->name) }}”? The assistant using it stops working immediately.')">
                                @csrf
                                <button type="submit" class="btn btn-outline btn-sm"><i class="fa-solid fa-link-slash"></i> Disconnect</button>
                            </form>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>

    @if(auth()->user()->isAdmin())
    <div class="table-card">
        <div class="card-header">
            <div class="card-header-icon"><i class="fa-solid fa-users"></i></div>
            <div class="card-header-text">
                <div class="card-title">Everyone's active connections</div>
                <div class="card-subtitle">As an admin you can disconnect any assistant, for example when a key leaks or someone leaves</div>
            </div>
        </div>
        @if($others->isEmpty() && $otherApps->isEmpty())
        <div class="empty-state"><i class="fa-solid fa-users"></i>No one else has an assistant connected.</div>
        @else
        <div class="table-wrap">
            <table>
                <thead><tr><th>Person</th><th>Name</th><th>Connected with</th><th>Last used</th><th>Expires</th><th style="text-align:right;">Actions</th></tr></thead>
                <tbody>
                    @foreach($otherApps as $app)
                    <tr>
                        <td data-label="Person"><div class="gxa-title-cell"><strong>{{ $app->user?->name ?? 'Removed user' }}</strong><span>{{ $app->user?->email }}</span></div></td>
                        <td data-label="Name">{{ $app->name }}</td>
                        <td data-label="Connected with" style="font-size:12.5px;color:var(--text-secondary);">Sign-in{{ $app->return_host ? ', returns to '.$app->return_host : '' }}</td>
                        <td data-label="Last used" style="font-size:12.5px;color:var(--text-muted);white-space:nowrap;">{{ $app->renewed_at->diffForHumans() }}</td>
                        <td data-label="Expires" style="font-size:12.5px;color:var(--text-muted);white-space:nowrap;">Renews while used</td>
                        <td data-label="Actions" style="text-align:right;">
                            @if($app->user)
                            <form method="POST" action="{{ route('genui.connections.apps.revoke', $app->client_id) }}" onsubmit="return confirm(@js('Disconnect '.$app->name.' for '.$app->user->name.'? Their assistant stops working immediately.'))">
                                @csrf
                                <input type="hidden" name="user_id" value="{{ $app->user->id }}">
                                <button type="submit" class="btn btn-outline btn-sm"><i class="fa-solid fa-link-slash"></i> Disconnect</button>
                            </form>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                    @foreach($others as $t)
                    <tr>
                        <td data-label="Person"><div class="gxa-title-cell"><strong>{{ $t->user?->name ?? 'Removed user' }}</strong><span>{{ $t->user?->email }}</span></div></td>
                        <td data-label="Name">{{ $t->name }}</td>
                        <td data-label="Connected with"><code style="font-size:12px;color:var(--text-secondary);">{{ $t->prefix }}…</code></td>
                        <td data-label="Last used" style="font-size:12.5px;color:var(--text-muted);white-space:nowrap;">{{ $t->last_used_at?->diffForHumans() ?? 'Never' }}</td>
                        <td data-label="Expires" style="font-size:12.5px;color:var(--text-muted);white-space:nowrap;">{{ $t->expires_at?->format('d M Y') ?? 'Never' }}</td>
                        <td data-label="Actions" style="text-align:right;">
                            <form method="POST" action="{{ route('genui.connections.revoke', $t) }}" onsubmit="return confirm('Disconnect “{{ addslashes($t->name) }}” for {{ addslashes($t->user?->name ?? 'this user') }}? Their assistant stops working immediately.')">
                                @csrf
                                <button type="submit" class="btn btn-outline btn-sm"><i class="fa-solid fa-link-slash"></i> Disconnect</button>
                            </form>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>
    @endif
</div>

@push('scripts')
<script>
(function () {
    // Copy buttons: say what happened on the button itself.
    document.querySelectorAll('[data-copy]').forEach((b) => b.addEventListener('click', async () => {
        const text = document.querySelector(b.dataset.copy)?.textContent.trim() || '';
        try { await navigator.clipboard.writeText(text); b.textContent = 'Copied'; }
        catch { const r = document.createRange(); r.selectNodeContents(document.querySelector(b.dataset.copy)); getSelection().removeAllRanges(); getSelection().addRange(r); b.textContent = 'Selected, press Ctrl+C'; }
        setTimeout(() => { b.textContent = 'Copy'; }, 2400);
    }));

    // Same rules as the server (StoreAccessTokenRequest), before submitting.
    const form = document.getElementById('gx-token-form');
    form?.addEventListener('submit', (e) => {
        const name = form.elements.name;
        const v = name.value.trim();
        const bad = v.length < 2 || v.length > 60;
        name.classList.toggle('is-invalid', bad);
        form.querySelector('[data-client-error="name"]').hidden = !bad;
        if (bad) { e.preventDefault(); name.focus(); }
    });
})();
</script>
@endpush

@endsection
