@extends('layouts.admin')

@section('title', 'Edit Floor — ' . $floor->floor_name)
@section('topbar-title', 'Edit Floor')

@push('styles')
<style>
/* The unit-removal panel. Local to this page: it is the only place where a
   number going down has to be paid for in records, so it is not a shared
   component. Tokens only, and nothing here touches .alert or .badge. */
.unit-removal {
    margin-top: var(--sp-5);
    padding-top: var(--sp-5);
    border-top: 1px solid var(--card-border);
}
.unit-removal[hidden] { display: none; }
.unit-removal-note {
    margin-top: 4px;
    font-size: var(--fs-sm);
    line-height: var(--lh-base);
    max-width: 62ch;
    opacity: 0.88;
}
/* One column, not the full width of a desktop card: these are short labels,
   and a 1500px row leaves the unit name and its state too far apart to read
   as one line. */
.unit-removal .alert,
.unit-removal-list,
.unit-removal-foot { max-width: 760px; }
.unit-removal .alert { margin-bottom: var(--sp-4); }
.unit-removal-list {
    list-style: none;
    margin: 0;
    padding: 0;
    max-height: 320px;
    overflow-y: auto;
    border: 1px solid var(--card-border);
    border-radius: var(--radius-sm);
    background: var(--input-bg);
}
.unit-removal-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--sp-3);
    padding: 7px var(--sp-3);
}
.unit-removal-row + .unit-removal-row { border-top: 1px solid var(--card-border); }
/* The unit name is what identifies the row, so it never gives up width. The
   badge beside it absorbs the squeeze instead. */
.unit-removal-row .form-check { flex: 0 0 auto; }
.unit-removal-row .form-check label { white-space: nowrap; }
.unit-removal-row > .badge { min-width: 0; }
/* A long tenant name is clipped rather than pushing the row wider than the
   screen — the full name is on the unit's own page. */
.unit-removal-tenant {
    max-width: 34ch;
    overflow: hidden;
    text-overflow: ellipsis;
}
.unit-removal-row.is-let { opacity: 0.62; }
.unit-removal-row.is-let label { cursor: not-allowed; }
/* The quota is met and this one was not picked, so its box is closed. Without
   a cue it looks tickable and does nothing. */
.unit-removal-row.is-locked { opacity: 0.45; }
.unit-removal-row.is-locked label,
.unit-removal-row.is-locked input { cursor: not-allowed; }
.unit-removal-state {
    font-size: var(--fs-xs);
    font-weight: 600;
    color: var(--text-muted);
    white-space: nowrap;
}
.unit-removal-foot {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--sp-3);
    margin-top: var(--sp-3);
    flex-wrap: wrap;
}
@media (max-width: 600px) {
    /* "Vacant" is the absence of a tenancy, and on a phone it costs a whole
       line per row to say so. The rows that carry a badge are the ones worth
       the width; the rest are vacant by not having one. */
    .unit-removal-state { display: none; }
    .unit-removal-tenant { max-width: 100%; }
}
.unit-removal-count {
    font-size: var(--fs-sm);
    font-weight: 700;
    color: var(--text-muted);
}
.unit-removal-count.is-met { color: var(--tone-success-fg); }
.unit-removal-foot .btn[hidden] { display: none; }
</style>
@endpush

@section('content')

@section('page-breadcrumb')
    <a href="{{ url('/dashboard') }}">Home</a>
    <i class="fa-solid fa-chevron-right"></i>
    <a href="{{ route('buildings.index') }}">Buildings</a>
    <i class="fa-solid fa-chevron-right"></i>
    <a href="{{ route('buildings.show', $building) }}?tab=floors">{{ $building->property_name }}</a>
    <i class="fa-solid fa-chevron-right"></i>
    <span>Edit Floor</span>
@endsection
@section('page-title')
    Edit — {{ $floor->floor_name }}
@endsection
@section('page-subtitle')
    Editing floor in <strong>{{ $building->property_name }}</strong>
@endsection
@section('page-back')
    <a href="{{ route('buildings.show', $building) }}?tab=floors" class="btn btn-outline" aria-label="Back to Floors">
        <i class="fa-solid fa-arrow-left"></i><span class="pagehead-back-label"> Back to Floors</span>
    </a>
@endsection



{{-- PAGE HEADER --}}

<form method="POST" action="{{ route('floors.update', $floor) }}" novalidate>
    @csrf
    @method('PUT')

    <div class="card">
        <div class="card-header">
            <div class="card-header-icon"><i class="fa-solid fa-layer-group"></i></div>
            <div>
                <h3>Floor Details</h3>
                <p>Update the floor information</p>
            </div>
        </div>
        <div class="card-body">
            <div class="form-grid">
                <div class="form-group">
                    <label>Floor Name <span class="required">*</span></label>
                    <input type="text" name="floor_name"
                        value="{{ old('floor_name', $floor->floor_name) }}"
                        placeholder="e.g. Floor 26"
                        class="{{ $errors->has('floor_name') ? 'error' : '' }}"
                        required autofocus>
                    @error('floor_name') <span class="field-error">{{ $message }}</span> @enderror
                </div>

                <div class="form-group">
                    <label>Floor Code</label>
                    <input type="text" name="floor_code"
                        value="{{ old('floor_code', $floor->floor_code) }}"
                        placeholder="e.g. FL26"
                        class="{{ $errors->has('floor_code') ? 'error' : '' }}">
                    @error('floor_code') <span class="field-error">{{ $message }}</span> @enderror
                </div>

                <div class="form-group">
                    <label>Block Name</label>
                    <input type="text" name="block_name"
                        value="{{ old('block_name', $floor->block_name) }}"
                        placeholder="e.g. Block 1"
                        class="{{ $errors->has('block_name') ? 'error' : '' }}">
                    @error('block_name') <span class="field-error">{{ $message }}</span> @enderror
                </div>

                <div class="form-group">
                    <label>Block Code</label>
                    <input type="text" name="block_code"
                        value="{{ old('block_code', $floor->block_code) }}"
                        placeholder="e.g. BL1"
                        class="{{ $errors->has('block_code') ? 'error' : '' }}">
                    @error('block_code') <span class="field-error">{{ $message }}</span> @enderror
                </div>

                <div class="form-group">
                    <label>Total No. of Units</label>
                    <input type="number" name="total_no_of_units" id="floorUnitCount"
                        value="{{ old('total_no_of_units', $floor->total_no_of_units) }}"
                        placeholder="e.g. 10"
                        min="1" max="{{ \App\Services\FloorUnitPlanner::MAX_UNITS }}"
                        data-held="{{ $units->count() }}"
                        class="{{ $errors->has('total_no_of_units') ? 'error' : '' }}">
                    @error('total_no_of_units') <span class="field-error">{{ $message }}</span> @enderror
                    <span class="form-text" data-unit-hint>
                        This floor has {{ $units->count() }} unit{{ $units->count() === 1 ? '' : 's' }}.
                        Raise this number and the missing ones are created for you.
                    </span>
                </div>
            </div>

            {{-- The consequence of the field above, so it sits with it rather
                 than in a card of its own. Hidden until the number actually
                 goes down; re-opened by the server when the submission came
                 back with something to fix. --}}
            @php
                $pickerOpen = $errors->has('remove_unit_ids')
                    || (old('total_no_of_units') !== null && old('total_no_of_units') !== ''
                        && (int) old('total_no_of_units') < $units->count());
                $chosen = collect(old('remove_unit_ids', []))->map(fn ($id) => (int) $id);
            @endphp
            <div class="unit-removal" data-removal-panel @if(! $pickerOpen) hidden @endif>
                <div class="alert alert-warning">
                    <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                    <div>
                        <strong data-removal-headline>
                            Choose which units to remove.
                        </strong>
                        <div class="unit-removal-note">
                            Removing a unit is permanent — it cannot be undone, and any invoice,
                            EWA bill, maintenance job or expense recorded against it loses the unit
                            it points at. Units that are currently let cannot be removed.
                        </div>
                    </div>
                </div>

                @error('remove_unit_ids') <span class="field-error">{{ $message }}</span> @enderror

                <ul class="unit-removal-list">
                    @foreach($units as $unit)
                        @php $let = $unit->activeContract; @endphp
                        <li class="unit-removal-row {{ $let ? 'is-let' : '' }}">
                            <div class="form-check">
                                <input type="checkbox"
                                       id="removeUnit{{ $unit->id }}"
                                       name="remove_unit_ids[]"
                                       value="{{ $unit->id }}"
                                       data-removal-box
                                       @if($let) disabled @endif
                                       @checked($chosen->contains($unit->id))>
                                <label for="removeUnit{{ $unit->id }}">{{ $unit->unit_name }}</label>
                            </div>
                            @if($let)
                                <span class="badge badge-green">
                                    <i class="fa-solid fa-lock" aria-hidden="true"></i>
                                    <span class="unit-removal-tenant">Let to {{ $let->tenant?->name ?? $let->payer ?? 'a tenant' }}</span>
                                </span>
                            @else
                                <span class="unit-removal-state">Vacant</span>
                            @endif
                        </li>
                    @endforeach
                </ul>

                <div class="unit-removal-foot">
                    <span class="unit-removal-count" data-removal-count aria-live="polite"></span>
                    <button type="button" class="btn btn-outline btn-sm" data-removal-auto>
                        Fill from vacant units
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div style="display:flex;gap:10px;margin-top:20px;justify-content:flex-end;">
        <a href="{{ route('buildings.show', $building) }}?tab=floors" class="btn btn-outline">
            <i class="fa-solid fa-xmark"></i> Cancel
        </a>
        <button type="submit" class="btn btn-primary btn-lg">
            <i class="fa-solid fa-floppy-disk"></i> Save Changes
        </button>
    </div>
</form>

@endsection

@push('scripts')
<script>
(function () {
    var count = document.getElementById('floorUnitCount');
    var panel = document.querySelector('[data-removal-panel]');
    if (!count || !panel) { return; }

    var held      = parseInt(count.getAttribute('data-held'), 10) || 0;
    var hint      = document.querySelector('[data-unit-hint]');
    var headline  = panel.querySelector('[data-removal-headline]');
    var tally     = panel.querySelector('[data-removal-count]');
    var autoBtn   = panel.querySelector('[data-removal-auto]');
    var boxes     = Array.prototype.slice.call(panel.querySelectorAll('[data-removal-box]'));
    var vacant    = boxes.filter(function (b) { return !b.disabled; });
    var form      = count.form;
    var baseHint  = hint ? hint.textContent : '';

    function target() {
        var v = count.value.trim();
        if (v === '') { return null; }
        var n = parseInt(v, 10);
        return isNaN(n) ? null : n;
    }

    function surplus() {
        var n = target();
        return (n === null || n >= held) ? 0 : held - n;
    }

    function chosen() {
        return boxes.filter(function (b) { return b.checked; });
    }

    function render() {
        var need = surplus();
        var n    = target();

        if (hint) {
            if (n !== null && n > held) {
                var make = n - held;
                hint.textContent = 'Saving will create ' + make + ' more unit' + (make === 1 ? '' : 's')
                    + ', bringing this floor to ' + n + '.';
            } else {
                hint.textContent = baseHint;
            }
        }

        if (need === 0) {
            panel.hidden = true;
            boxes.forEach(function (b) { b.checked = false; });
            return;
        }

        panel.hidden = false;
        headline.textContent = 'Lowering this floor from ' + held + ' to ' + n + ' removes '
            + need + ' unit' + (need === 1 ? '' : 's') + '. Choose which.';

        var picked = chosen();
        // Trim anything chosen above the new quota, newest first, so the
        // number in the field and the number ticked never disagree.
        while (picked.length > need) { picked.pop().checked = false; picked = chosen(); }

        var full = picked.length === need;
        tally.textContent = picked.length + ' of ' + need + ' chosen';
        tally.classList.toggle('is-met', full);

        // The quota is a limit you can feel: once it is met the rest stop
        // accepting ticks, rather than letting you overshoot and be told later.
        vacant.forEach(function (b) {
            var locked = full && !b.checked;
            b.disabled = locked;
            b.closest('.unit-removal-row').classList.toggle('is-locked', locked);
        });

        if (autoBtn) {
            autoBtn.hidden = full || vacant.length < need;
            autoBtn.textContent = picked.length
                ? 'Fill the rest from vacant units'
                : 'Choose the first ' + need + ' vacant unit' + (need === 1 ? '' : 's');
        }
    }

    count.addEventListener('input', render);
    panel.addEventListener('change', function (e) {
        if (e.target.matches('[data-removal-box]')) { render(); }
    });

    if (autoBtn) {
        autoBtn.addEventListener('click', function () {
            var need = surplus();
            vacant.forEach(function (b) { b.disabled = false; });
            for (var i = 0; i < vacant.length && chosen().length < need; i++) {
                if (!vacant[i].checked) { vacant[i].checked = true; }
            }
            render();
        });
    }

    if (form) {
        form.addEventListener('submit', function (e) {
            var need = surplus();
            if (need === 0 || chosen().length === need) { return; }
            e.preventDefault();
            tally.textContent = 'Choose ' + (need - chosen().length) + ' more unit'
                + ((need - chosen().length) === 1 ? '' : 's') + ' to remove — ' + chosen().length
                + ' of ' + need + ' chosen.';
            tally.classList.remove('is-met');
            panel.scrollIntoView({ block: 'center', behavior: 'smooth' });
        });
    }

    render();
})();
</script>
@endpush
