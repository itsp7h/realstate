{{-- AI reports is one module seen four ways: what the assistant made, how an
     assistant connects, which browser tabs can show its work, and (admins)
     the switches. Real links, so back/bookmark/middle-click all work.
     Pass $active: library | connections | displays | playground | settings. --}}
<nav class="tab-bar" aria-label="AI reports">
    @php($canUse = app(\App\GenUI\Settings::class)->userMayUse(auth()->user()))
    @if($canUse)
    <a href="{{ route('genui.library.index') }}" class="tab-btn {{ $active === 'library' ? 'active' : '' }}" @if($active === 'library') aria-current="page" @endif>
        <i class="fa-solid fa-folder-open"></i> Library
    </a>
    <a href="{{ route('genui.connections.index') }}" class="tab-btn {{ $active === 'connections' ? 'active' : '' }}" @if($active === 'connections') aria-current="page" @endif>
        <i class="fa-solid fa-plug"></i> Assistants
    </a>
    <a href="{{ route('genui.connections.displays') }}" class="tab-btn {{ $active === 'displays' ? 'active' : '' }}" @if($active === 'displays') aria-current="page" @endif>
        <i class="fa-solid fa-display"></i> Screens
    </a>
    @endif
    @if($canUse && auth()->user()?->isAdmin() && config('genui.playground'))
    <a href="{{ route('genui.playground.index') }}" class="tab-btn {{ $active === 'playground' ? 'active' : '' }}" @if($active === 'playground') aria-current="page" @endif>
        <i class="fa-solid fa-flask"></i> Playground
    </a>
    @endif
    @if(auth()->user()?->isAdmin())
    <a href="{{ route('genui.settings.edit') }}" class="tab-btn {{ $active === 'settings' ? 'active' : '' }}" @if($active === 'settings') aria-current="page" @endif>
        <i class="fa-solid fa-sliders"></i> Settings
    </a>
    @endif
</nav>
