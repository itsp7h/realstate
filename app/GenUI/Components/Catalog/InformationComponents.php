<?php

namespace App\GenUI\Components\Catalog;

use App\GenUI\Components\ComponentSpec as C;
use App\GenUI\Components\Props as P;
use App\GenUI\Schema\S;

final class InformationComponents
{
    /** @return list<C> */
    public static function specs(): array
    {
        $field = S::obj([
            'key' => P::column(),
            'label' => S::str(60),
            'format' => P::format(),
            'icon' => P::icon(),
        ], ['key']);

        return [
            new C('heading', 'information', 'Heading',
                'A section or report heading with an optional eyebrow label and icon.',
                P::obj([
                    'text' => S::str(200),
                    'eyebrow' => S::str(80),
                    'level' => S::int(1, 3),
                    'align' => S::enum(['start', 'center']),
                    'icon' => P::icon(),
                ], ['text']),
                layout: ['default_span' => 12, 'min_span' => 4],
                print: ['keep_with_next' => true],
                a11y: 'Rendered as h2–h4 according to level.'),

            new C('executive_summary', 'information', 'Executive summary',
                'The headline finding and 2–6 supporting points. Put it first in executive reports.',
                P::obj([
                    'headline' => S::str(220),
                    'body' => S::text(2000),
                    'points' => S::arr(S::str(300), 8),
                    'verdict' => S::obj(['label' => S::str(40), 'tone' => P::tone()], ['label']),
                ], ['headline']),
                layout: ['default_span' => 12, 'min_span' => 6],
                print: ['keep_together' => true],
                useWhen: 'Opening a report for decision makers.'),

            new C('rich_text', 'information', 'Rich text',
                'Paragraphs with light markup: **bold**, *italic*, "- " bullets, "1. " numbered lists, blank line = new paragraph. No HTML.',
                P::obj([
                    'text' => S::text(6000),
                    'size' => S::enum(['sm', 'md', 'lg']),
                    'columns' => S::int(1, 2),
                ], ['text']),
                layout: ['default_span' => 12, 'min_span' => 4],
                print: ['behavior' => 'flow']),

            new C('section_divider', 'information', 'Section divider',
                'A quiet break between report chapters, optionally numbered.',
                P::obj(['label' => S::str(120), 'number' => S::str(8)]),
                contexts: ['report'],
                layout: ['default_span' => 12],
                print: ['keep_with_next' => true]),

            new C('profile_card', 'information', 'Profile card',
                'Identity card for one entity (tenant, building, person): name, subtitle, status and key facts read from one row of the bound data.',
                P::obj([
                    'name_field' => P::column('Column with the display name'),
                    'subtitle_field' => P::column(),
                    'status_field' => P::column(),
                    'status_tones' => S::map(P::tone(), 20)->describe('Maps status values to tones, e.g. {"Active":"positive"}.'),
                    'fields' => S::arr($field, 12),
                    'icon' => P::icon(),
                    'row' => P::rowSelector(),
                ], ['name_field']),
                binding: 'required',
                dataRoles: ['name_field' => 'entity name', 'fields[].key' => 'facts shown under the name'],
                layout: ['default_span' => 4, 'min_span' => 3],
                print: ['keep_together' => true]),

            new C('entity_overview', 'information', 'Entity overview',
                'A wide banner introducing the subject of the report: big name, descriptor and a row of 2–6 facts.',
                P::obj([
                    'name_field' => P::column(),
                    'descriptor_field' => P::column(),
                    'fields' => S::arr($field, 6),
                    'icon' => P::icon(),
                    'row' => P::rowSelector(),
                ], ['name_field']),
                binding: 'required',
                layout: ['default_span' => 12, 'min_span' => 8],
                print: ['keep_together' => true]),

            new C('key_value', 'information', 'Key–value list',
                'Labelled facts in a compact two-column list, read from one row.',
                P::obj([
                    'fields' => S::arr($field, 24)->min(1),
                    'columns' => S::int(1, 3),
                    'row' => P::rowSelector(),
                ], ['fields']),
                binding: 'required',
                layout: ['default_span' => 4, 'min_span' => 3],
                print: ['keep_together' => true]),

            new C('metadata_grid', 'information', 'Metadata grid',
                'Dense grid of small labelled facts (codes, dates, references).',
                P::obj([
                    'fields' => S::arr($field, 24)->min(1),
                    'columns' => S::int(2, 6),
                    'row' => P::rowSelector(),
                ], ['fields']),
                binding: 'required',
                layout: ['default_span' => 12, 'min_span' => 6]),

            new C('contact_card', 'information', 'Contact information',
                'Phone, email and address of an entity, read from one row.',
                P::obj([
                    'name_field' => P::column(),
                    'phone_field' => P::column(),
                    'email_field' => P::column(),
                    'address_field' => P::column(),
                    'row' => P::rowSelector(),
                ]),
                binding: 'required',
                layout: ['default_span' => 4, 'min_span' => 3],
                a11y: 'Email and phone are exposed as text, not live links, inside reports.'),

            new C('status_indicator', 'information', 'Status indicator',
                'A labelled status pill with tone, read from data (e.g. lease status).',
                P::obj([
                    'label' => S::str(80),
                    'value_field' => P::column(),
                    'tones' => S::map(P::tone(), 20),
                    'row' => P::rowSelector(),
                ], ['value_field']),
                binding: 'required',
                layout: ['default_span' => 3, 'min_span' => 2],
                a11y: 'Status is always written as text, never colour alone.'),

            new C('finding', 'information', 'Highlighted finding',
                'One analytical finding: a short claim, explanation and severity. Wording is AI-authored; cite the binding it rests on via evidence.',
                P::obj([
                    'title' => S::str(160),
                    'text' => S::text(800),
                    'severity' => S::enum(['info', 'low', 'medium', 'high', 'critical']),
                    'icon' => P::icon(),
                    'evidence' => S::arr(S::id(), 6)->describe('Binding ids this finding is based on.'),
                    'kind' => S::enum(['fact', 'interpretation', 'estimate', 'forecast'])->describe('Labelled on screen so readers can tell facts from interpretation.'),
                ], ['title']),
                layout: ['default_span' => 6, 'min_span' => 3],
                print: ['keep_together' => true]),

            new C('recommendation', 'information', 'Recommendation',
                'An action the reader should consider, with rationale, priority and optional owner.',
                P::obj([
                    'title' => S::str(160),
                    'text' => S::text(800),
                    'priority' => S::enum(['low', 'medium', 'high']),
                    'owner' => S::str(80),
                    'due' => S::str(40),
                ], ['title']),
                layout: ['default_span' => 6, 'min_span' => 3],
                print: ['keep_together' => true]),

            new C('callout', 'information', 'Warning / callout',
                'A boxed note for warnings, caveats or important context.',
                P::obj([
                    'title' => S::str(120),
                    'text' => S::text(800),
                    'tone' => P::tone(),
                    'icon' => P::icon(),
                ], ['text']),
                layout: ['default_span' => 12, 'min_span' => 3],
                print: ['keep_together' => true]),

            new C('evidence_reference', 'information', 'Evidence reference',
                'Lists the data sources behind the report: dataset, period, snapshot time and provenance of each binding.',
                P::obj([
                    'bindings' => S::arr(S::id(), 20)->describe('Binding ids to cite. Default: all.'),
                    'note' => S::str(300),
                ]),
                layout: ['default_span' => 12, 'min_span' => 4],
                print: ['behavior' => 'appendix_friendly']),

            new C('methodology', 'information', 'Methodology',
                'How figures were calculated: the AI-written explanation plus the server-side calculation notes of each cited binding.',
                P::obj([
                    'text' => S::text(3000),
                    'bindings' => S::arr(S::id(), 20),
                ]),
                layout: ['default_span' => 12, 'min_span' => 6],
                print: ['behavior' => 'appendix_friendly']),

            new C('quote', 'information', 'Quote',
                'A pull quote with attribution. Only quote real, sourced statements.',
                P::obj([
                    'text' => S::str(400),
                    'attribution' => S::str(120),
                    'role' => S::str(120),
                ], ['text']),
                layout: ['default_span' => 6, 'min_span' => 4]),
        ];
    }
}
