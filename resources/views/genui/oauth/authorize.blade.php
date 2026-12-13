@extends('layouts.auth')

{{-- ── Connect an AI app (OAuth consent) ──────────────────────────────────────
     Reached from claude.ai or a Claude app after the person signs in. It has
     one question to ask, so it uses the centred auth card like password
     reset, not the admin shell.

     The one designed moment is the link at the top: the app asking (its
     initial) joined to the account it is asking for (the person's avatar,
     name and email). It is dashed while the question is open and turns solid
     while "Allow access" is pointed at or focused, so the screen shows what
     the button will do. The company is already named by the brand above the
     card, so it is not repeated here.

     $client->name comes from the app's own registration, so it is only ever
     escaped text, and the return host is shown beside it: an impostor calling
     itself "Claude" still has to say where it sends you. --}}

@php
    $appName = $client->name;
    $appInitial = mb_strtoupper(mb_substr($appName ?: '?', 0, 1));
@endphp

@section('title', $allowed ? 'Allow '.$appName : 'AI reports are not available')

@push('auth-styles')
<style>
    .oa-link {
        display: flex;
        align-items: center;
        gap: var(--sp-3);
        margin-bottom: var(--sp-6);
    }
    .oa-mark {
        flex: 0 0 auto;
        width: 48px;
        height: 48px;
        border-radius: var(--radius-sm);
        display: grid;
        place-items: center;
    }
    .oa-mark-app {
        background: var(--tone-accent-bg);
        border: 1px solid var(--tone-accent-border);
        color: var(--tone-accent-fg);
        font-family: var(--font-display);
        font-size: var(--fs-xl);
        font-weight: 700;
    }
    .oa-wire {
        flex: 0 0 40px;
        border-top: 2px dashed var(--tone-accent-border);
        transition: border-color .2s ease, border-top-style 0s;
    }
    .oa-card-allow:has(.oa-allow:hover, .oa-allow:focus-visible) .oa-wire {
        border-top-style: solid;
        border-top-color: var(--tone-accent-fg);
    }
    .oa-refused .oa-wire { border-top-color: var(--card-border); }
    .oa-mark-refused {
        background: var(--tone-neutral-bg);
        border-color: var(--tone-neutral-border);
        color: var(--text-muted);
    }

    .oa-account { display: flex; align-items: center; gap: var(--sp-3); min-width: 0; flex: 1; }
    .oa-avatar {
        flex: 0 0 48px;
        width: 48px;
        height: 48px;
        border-radius: 50%;
        object-fit: cover;
        display: grid;
        place-items: center;
        background: var(--sidebar-bg);
        color: var(--text-sidebar-active);
        font-family: var(--font-display);
        font-weight: 600;
        font-size: var(--fs-md);
    }
    .oa-account-text { min-width: 0; line-height: var(--lh-snug); }
    .oa-account-text strong { display: block; color: var(--text-primary); font-size: var(--fs-sm); font-weight: 600; }
    .oa-account-text span {
        display: block;
        color: var(--text-muted);
        font-size: var(--fs-xs);
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .oa-title { text-wrap: balance; }
    .oa-signout {
        background: none;
        border: 0;
        padding: 0;
        color: var(--text-secondary);
        font: inherit;
        font-weight: 500;
        cursor: pointer;
    }
    .oa-signout:hover { color: var(--tone-accent-fg); text-decoration: underline; }
    .oa-signout:focus-visible { outline: var(--focus-outline); outline-offset: 2px; border-radius: 2px; }
    .oa-foot p { margin: 0 0 var(--sp-1); }

    .oa-h {
        font-size: var(--fs-sm);
        font-weight: 600;
        color: var(--text-secondary);
        margin-bottom: var(--sp-2);
    }
    .oa-list {
        list-style: none;
        margin: 0 0 var(--sp-5);
        padding: 0;
        display: grid;
        gap: var(--sp-2);
    }
    .oa-list li {
        display: grid;
        grid-template-columns: 18px 1fr;
        gap: var(--sp-2);
        font-size: var(--fs-sm);
        line-height: var(--lh-base);
        color: var(--text-primary);
    }
    .oa-list i { margin-top: 3px; font-size: 13px; text-align: center; }
    .oa-list-can i { color: var(--tone-success-fg); }
    .oa-list-cannot i { color: var(--text-muted); }

    .oa-actions {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: var(--sp-3);
        margin-top: var(--sp-6);
    }
    .oa-actions form, .oa-actions .btn { width: 100%; }
    .oa-actions-single { grid-template-columns: 1fr; }
    .oa-return {
        margin-top: var(--sp-3);
        font-size: var(--fs-xs);
        color: var(--text-muted);
        text-align: center;
    }
    .oa-return strong { color: var(--text-secondary); font-weight: 600; }
    .oa-foot {
        margin-top: var(--sp-5);
        text-align: center;
        font-size: var(--fs-sm);
        color: var(--text-muted);
        line-height: var(--lh-base);
    }
    @media (max-width: 430px) {
        .oa-actions { grid-template-columns: 1fr; }
        .oa-actions .oa-allow-form { order: -1; }
    }
    @media (prefers-reduced-motion: reduce) {
        .oa-wire { transition: none; }
    }
</style>
@endpush

@section('auth-content')
<div class="{{ $allowed ? 'oa-card-allow' : 'oa-refused' }}">
    <div class="oa-link">
        <span class="oa-mark oa-mark-app {{ $allowed ? '' : 'oa-mark-refused' }}" aria-hidden="true">{{ $appInitial }}</span>
        <span class="oa-wire" aria-hidden="true"></span>
        <div class="oa-account">
            @if($user->photoUrl())
                <img class="oa-avatar" src="{{ $user->photoUrl() }}" alt="">
            @else
                <span class="oa-avatar" aria-hidden="true">{{ $user->initial() }}</span>
            @endif
            <div class="oa-account-text">
                <strong>{{ $user->name }}</strong>
                <span>{{ $user->email }}</span>
            </div>
        </div>
    </div>

    @if($allowed)
        <h1 class="auth-title oa-title">Allow {{ $appName }} to use your account?</h1>
        <p class="auth-lede">It will work as you and see only what your account can already see.</p>
    @else
        <h1 class="auth-title oa-title">AI reports aren't switched on for your account</h1>
        <p class="auth-lede">{{ $appName }} asked to connect, but your role can't use AI reports yet. An administrator can turn them on in AI reports settings.</p>
    @endif

    @if($allowed)
        <h2 class="oa-h">It will be able to</h2>
        <ul class="oa-list oa-list-can">
            <li><i class="fa-solid fa-check" aria-hidden="true"></i><span>Read the company records your account can open</span></li>
            <li><i class="fa-solid fa-check" aria-hidden="true"></i><span>Make reports and presentations and keep them in your AI reports library</span></li>
            <li><i class="fa-solid fa-check" aria-hidden="true"></i><span>Show them on screens you've connected, and export them as PDF or slides</span></li>
        </ul>
        <h2 class="oa-h">It won't be able to</h2>
        <ul class="oa-list oa-list-cannot">
            <li><i class="fa-solid fa-ban" aria-hidden="true"></i><span>Change or delete any building, unit, tenant, lease or accounting record</span></li>
        </ul>
    @endif

    <div class="oa-actions {{ $allowed ? '' : 'oa-actions-single' }}">
        <form method="POST" action="{{ route('passport.authorizations.deny') }}">
            @csrf
            @method('DELETE')
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button type="submit" class="btn btn-outline btn-lg">{{ $allowed ? 'Cancel' : 'Go back to '.$appName }}</button>
        </form>
        @if($allowed)
        <form method="POST" action="{{ route('passport.authorizations.approve') }}" class="oa-allow-form">
            @csrf
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button type="submit" class="btn btn-primary btn-lg oa-allow">Allow access</button>
        </form>
        @endif
    </div>

    @if($returnHost)
        <p class="oa-return">{{ $allowed ? 'Either way, you' : 'You' }}'ll go back to <strong>{{ $returnHost }}</strong>.</p>
    @endif
</div>
@endsection

@section('auth-footer')
    <div class="oa-foot">
        @if($allowed)<p>You can disconnect it at any time from AI reports, on the Connections page.</p>@endif
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            Not {{ $user->name }}? <button type="submit" class="oa-signout">Sign out</button>
        </form>
    </div>
@endsection
