@extends('layouts.admin')

@section('title', 'Edit Tenant — ' . $tenant->name)
@section('topbar-title', 'Edit Tenant')

@section('content')

@section('page-breadcrumb')
    <a href="{{ url('/dashboard') }}">Home</a>
    <i class="fa-solid fa-chevron-right"></i>
    <a href="{{ route('tenants.index') }}">Tenants</a>
    <i class="fa-solid fa-chevron-right"></i>
    <span>Edit</span>
@endsection
@section('page-title', 'Edit Tenant')
@section('page-subtitle')
    Update profile information for {{ $tenant->name }}
@endsection
@section('page-back')
    <a href="{{ route('tenants.index') }}" class="btn btn-outline" aria-label="Back to Tenants">
        <i class="fa-solid fa-arrow-left"></i><span class="pagehead-back-label"> Back to Tenants</span>
    </a>
@endsection

@section('page-actions')
    <a href="{{ route('tenants.show', $tenant) }}" class="btn btn-outline">
        <i class="fa-regular fa-eye"></i> View Profile
    </a>
@endsection


<form method="POST" action="{{ route('tenants.update', $tenant) }}" novalidate>
    @csrf @method('PUT')

    <div class="section-stack">

        {{-- TENANT TYPE --}}
        <div class="card">
            <div class="card-header">
                <div class="card-header-icon"><i class="fa-solid fa-user-tag"></i></div>
                <div>
                    <h3>Tenant Type</h3>
                    <p>Is this tenant an individual person or a company?</p>
                </div>
            </div>
            <div class="card-body">
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;max-width:400px;">
                    @foreach(['individual' => ['fa-user','var(--success)','Individual'], 'company' => ['fa-building-user','var(--info)','Company']] as $val => [$icon, $color, $label])
                    <div style="position:relative;">
                        <input type="radio" name="tenant_type" id="type_{{ $val }}" value="{{ $val }}"
                            {{ old('tenant_type', $tenant->tenant_type) === $val ? 'checked' : '' }}
                            style="position:absolute;opacity:0;width:0;height:0;" required>
                        <label for="type_{{ $val }}" style="
                            display:flex;align-items:center;gap:10px;
                            padding:13px 16px;border-radius:var(--radius-sm);
                            border:1.5px solid var(--card-border);cursor:pointer;
                            font-size:13.5px;font-weight:600;color:var(--text-secondary);
                            transition:all 0.18s;background:var(--page-bg);">
                            <i class="fa-solid {{ $icon }}" style="color:{{ $color }};font-size:16px;"></i>
                            {{ $label }}
                        </label>
                    </div>
                    @endforeach
                </div>
                @error('tenant_type')
                    <div style="margin-top:8px;font-size:11px;color:var(--danger);display:flex;align-items:center;gap:4px;">
                        <i class="fa-solid fa-circle-exclamation"></i> {{ $message }}
                    </div>
                @enderror
            </div>
        </div>

        {{-- IDENTITY --}}
        <div class="card">
            <div class="card-header">
                <div class="card-header-icon"><i class="fa-solid fa-id-card"></i></div>
                <div>
                    <h3>Identity</h3>
                    <p>Name and identification details</p>
                </div>
            </div>
            <div class="card-body">
                <div class="form-grid">

                    <div class="form-group col-span-2">
                        <label>Full Name / Company Name <span class="required">*</span></label>
                        <input type="text" name="name"
                            class="{{ $errors->has('name') ? 'error' : '' }}"
                            value="{{ old('name', $tenant->name) }}"
                            placeholder="e.g. Ahmed Al-Khalifa"
                            required maxlength="255">
                        @error('name') <span class="field-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="form-group">
                        <label>ID / CR Number</label>
                        <input type="text" name="id_cr_number"
                            class="{{ $errors->has('id_cr_number') ? 'error' : '' }}"
                            value="{{ old('id_cr_number', $tenant->id_cr_number) }}"
                            placeholder="e.g. 840912345" maxlength="100">
                        @error('id_cr_number') <span class="field-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="form-group">
                        <label>Nationality / Country</label>
                        <input type="text" name="nationality_country"
                            class="{{ $errors->has('nationality_country') ? 'error' : '' }}"
                            value="{{ old('nationality_country', $tenant->nationality_country) }}"
                            placeholder="e.g. Bahraini" maxlength="100">
                        @error('nationality_country') <span class="field-error">{{ $message }}</span> @enderror
                    </div>

                </div>
            </div>
        </div>

        {{-- CONTACT --}}
        <div class="card">
            <div class="card-header">
                <div class="card-header-icon"><i class="fa-solid fa-address-book"></i></div>
                <div>
                    <h3>Contact Information</h3>
                    <p>Phone number and email address</p>
                </div>
            </div>
            <div class="card-body">
                <div class="form-grid">

                    <div class="form-group">
                        <label>Phone</label>
                        <input type="text" name="phone"
                            class="{{ $errors->has('phone') ? 'error' : '' }}"
                            value="{{ old('phone', $tenant->phone) }}"
                            placeholder="+973 3300 0000" maxlength="50">
                        @error('phone') <span class="field-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" name="email"
                            class="{{ $errors->has('email') ? 'error' : '' }}"
                            value="{{ old('email', $tenant->email) }}"
                            placeholder="tenant@email.com" maxlength="255">
                        @error('email') <span class="field-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="form-group col-span-2">
                        <label>Address</label>
                        <input type="text" name="address"
                            class="{{ $errors->has('address') ? 'error' : '' }}"
                            value="{{ old('address', $tenant->address) }}"
                            placeholder="e.g. MP 2, Bldg# 233, Road# 3332, Block# 333, Bahrain" maxlength="500">
                        @error('address') <span class="field-error">{{ $message }}</span> @enderror
                    </div>

                </div>
            </div>
        </div>

        {{-- REMARKS --}}
        <div class="card">
            <div class="card-header">
                <div class="card-header-icon"><i class="fa-solid fa-note-sticky"></i></div>
                <div>
                    <h3>Remarks</h3>
                    <p>Anything worth knowing about this tenant, in your own words</p>
                </div>
            </div>
            <div class="card-body">
                <div class="form-grid">
                    <div class="form-group col-span-2">
                        {{-- The card header above is already the field's
                             name; a second "Remarks" two lines under it
                             labels nothing. Kept for screen readers,
                             which do not see the header as a label. --}}
                        <label for="tenant_remarks" class="sr-only">Remarks</label>
                        <textarea id="tenant_remarks" name="remarks" rows="4" maxlength="500"
                            class="{{ $errors->has('remarks') ? 'error' : '' }}"
                            placeholder="e.g. Prefers to be contacted on WhatsApp. Pays in two instalments by arrangement.">{{ old('remarks', $tenant->remarks) }}</textarea>
                        @error('remarks') <span class="field-error">{{ $message }}</span> @enderror
                        {{-- Say what this remark covers, because the scope
                             is the whole question: it rides along on every
                             lease the tenant holds, which is wrong for
                             anything about one particular flat. The tenant's
                             profile lists each lease with its own Add link. --}}
                        <span class="form-text">
                            About the tenant themselves, so it shows on every lease they hold. A note about one particular flat belongs on that lease instead. Up to 500 characters.
                        </span>
                    </div>
                </div>
            </div>
        </div>

        {{-- ACTIONS --}}
        <div style="display:flex;gap:10px;justify-content:flex-end;padding-bottom:8px;">
            <a href="{{ route('tenants.index') }}" class="btn btn-outline">Cancel</a>
            <button type="submit" class="btn btn-primary btn-lg">
                <i class="fa-solid fa-floppy-disk"></i> Save Changes
            </button>
        </div>

    </div>
</form>

@endsection

@push('scripts')
<script>
// Sync radio label styles on load and change
function syncTypeLabels() {
    document.querySelectorAll('input[name="tenant_type"]').forEach(radio => {
        const label = document.querySelector(`label[for="${radio.id}"]`);
        if (!label) return;
        if (radio.checked) {
            label.style.borderColor = 'var(--accent)';
            label.style.background  = 'var(--accent-dim)';
            label.style.color       = 'var(--text-primary)';
            label.style.boxShadow   = '0 0 0 3px var(--accent-dim)';
        } else {
            label.style.borderColor = 'var(--card-border)';
            label.style.background  = 'var(--page-bg)';
            label.style.color       = 'var(--text-secondary)';
            label.style.boxShadow   = 'none';
        }
    });
}
document.querySelectorAll('input[name="tenant_type"]').forEach(r => r.addEventListener('change', syncTypeLabels));
syncTypeLabels();

/* The overview's "Add ›" links arrive as ?focus=<field>. Put the cursor in
   the field they came from: a reader who tapped "Add" next to Phone has
   already said which field they mean, and making them find it again in a
   form of fifteen is asking the question twice. Only fields that exist on
   this form can be named, so an unknown value is simply ignored. */
(function () {
    const want = new URLSearchParams(location.search).get('focus');
    if (! want) return;
    const field = document.querySelector(`[name="${CSS.escape(want)}"]`);
    if (! field) return;
    field.scrollIntoView({block: 'center', behavior: 'instant'});
    field.focus({preventScroll: true});
})();
</script>
@endpush
