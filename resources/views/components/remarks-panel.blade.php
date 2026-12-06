{{-- ═══════════════════════════ REMARKS ═══════════════════════════
     Everything written about a record and about the records it is tied
     to, on one card. See app-core.css §4.3d for why both sides appear
     together and why attribution carries the weight it does.

     A remark is only ever edited where it lives, so each entry carries
     its own link home. The record you are looking at is marked `own`:
     it gets the accent rule, and when it has nothing written it offers
     to be written instead of being dropped. Entries belonging to other
     records are dropped when empty — an absent note on a different
     record is not this page's business.

     Props
       title    the card's heading.                default "Remarks"
       entries  [[ 'own'    => true,               // the record in hand
                   'source' => 'On this contract', // who it belongs to
                   'href'   => route(…),           // optional, links `source`
                   'value'  => $contract->remarks, // null when unwritten
                   'edit'   => route(…),           // where it is written
                   'addLabel' => 'Add a remark' ]] // own + empty only --}}
@props([
    'title'   => 'Remarks',
    'entries' => [],
])
@php
    // An entry earns its place if it says something, or if it is this
    // record's own and can therefore be filled in from here.
    $shown = array_values(array_filter($entries, fn ($e) => filled($e['value'] ?? null) || ($e['own'] ?? false)));
@endphp
@if($shown)
<div class="card">
    <div class="card-header">
        <div class="card-header-icon is-neutral"><i class="fa-solid fa-note-sticky"></i></div>
        <h3>{{ $title }}</h3>
    </div>
    <div class="card-body">
        <div class="remark-stack">
            @foreach($shown as $entry)
                @php
                    $own   = $entry['own'] ?? false;
                    $value = $entry['value'] ?? null;
                @endphp
                <div class="remark {{ $own ? 'is-own' : '' }}">
                    <div class="remark-head">
                        <div class="remark-src">
                            @if(! empty($entry['href']))
                                <a href="{{ $entry['href'] }}">{{ $entry['source'] }}</a>
                            @else
                                {{ $entry['source'] }}
                            @endif
                        </div>
                        @if(filled($value) && ! empty($entry['edit']))
                            <a class="remark-edit" href="{{ $entry['edit'] }}">Edit</a>
                        @endif
                    </div>

                    @if(filled($value))
                        <p class="remark-body">{{ $value }}</p>
                    @else
                        {{-- §4.3c's rule: nothing on file is an invitation,
                             not a status. Only reachable for `own`. --}}
                        <a class="remark-add" href="{{ $entry['edit'] }}">
                            {{ $entry['addLabel'] ?? 'Add a remark' }}<i class="fa-solid fa-chevron-right"></i>
                        </a>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</div>
@endif
