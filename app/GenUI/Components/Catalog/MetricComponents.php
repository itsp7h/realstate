<?php

namespace App\GenUI\Components\Catalog;

use App\GenUI\Components\ComponentSpec as C;
use App\GenUI\Components\Props as P;
use App\GenUI\Schema\S;

final class MetricComponents
{
    private const NUMERIC = ['integer', 'decimal', 'money', 'percent'];

    /** @return list<C> */
    public static function specs(): array
    {
        $kpiItem = S::obj([
            'value' => P::column('Column holding the figure'),
            'label' => S::str(60),
            'format' => P::format(),
            'compare' => P::column('Column holding the comparison figure (e.g. last period)'),
            'compare_label' => S::str(40),
            'icon' => P::icon(),
            'tone_rule' => P::toneRule(),
        ], ['value', 'label']);

        return [
            new C('kpi_card', 'metric', 'KPI card',
                'One headline figure with label, optional comparison delta, icon and sparkline.',
                P::obj([
                    'value' => P::column(),
                    'label' => S::str(60),
                    'format' => P::format(),
                    'compare' => P::column(),
                    'compare_label' => S::str(40),
                    'delta' => S::enum(['percent', 'absolute', 'none']),
                    'tone_rule' => P::toneRule(),
                    'icon' => P::icon(),
                    'sparkline' => S::obj(['binding' => S::id(), 'x' => P::column(), 'y' => P::column()], ['binding', 'y'])
                        ->describe('Optional trend from another binding.'),
                    'row' => P::rowSelector(),
                    'animate' => S::bool()->describe('Count up on entrance.'),
                ], ['value', 'label']),
                binding: 'required',
                dataRoles: ['value' => 'the figure', 'compare' => 'baseline for the delta'],
                columnTypes: self::NUMERIC,
                layout: ['default_span' => 3, 'min_span' => 2],
                print: ['keep_together' => true],
                a11y: 'Delta direction is stated in words for screen readers.'),

            new C('kpi_grid', 'metric', 'KPI grid',
                'A strip of 2–8 KPIs. Either several columns of one row (items), or one KPI per row (label_field + value_field).',
                P::obj([
                    'items' => S::arr($kpiItem, 8),
                    'label_field' => P::column(),
                    'value_field' => P::column(),
                    'compare_field' => P::column(),
                    'format' => P::format(),
                    'columns' => S::int(2, 6),
                    'tone_rule' => P::toneRule(),
                    'row' => P::rowSelector(),
                    'animate' => S::bool(),
                ]),
                binding: 'required',
                columnTypes: self::NUMERIC,
                layout: ['default_span' => 12, 'min_span' => 6],
                print: ['keep_together' => true]),

            new C('comparison_metric', 'metric', 'Comparison metric',
                'Two figures side by side (A vs B) with the difference between them.',
                P::obj([
                    'a' => S::obj(['value' => P::column(), 'label' => S::str(60), 'row' => P::rowSelector()], ['value', 'label']),
                    'b' => S::obj(['value' => P::column(), 'label' => S::str(60), 'row' => P::rowSelector()], ['value', 'label']),
                    'format' => P::format(),
                    'tone_rule' => P::toneRule(),
                    'title' => S::str(80),
                ], ['a', 'b']),
                binding: 'required',
                columnTypes: self::NUMERIC,
                layout: ['default_span' => 6, 'min_span' => 3]),

            new C('variance_indicator', 'metric', 'Percentage change / variance',
                'Change between a current and a base figure, as % and absolute, coloured by tone rule.',
                P::obj([
                    'value' => P::column(),
                    'base' => P::column(),
                    'label' => S::str(80),
                    'format' => P::format(),
                    'tone_rule' => P::toneRule(),
                    'row' => P::rowSelector(),
                ], ['value', 'base']),
                binding: 'required',
                columnTypes: self::NUMERIC,
                layout: ['default_span' => 3, 'min_span' => 2]),

            new C('progress_bar', 'metric', 'Progress indicator',
                'Horizontal progress bars — one per row with label_field, or a single bar.',
                P::obj([
                    'value' => P::column(),
                    'max' => P::column('Column with the 100% value'),
                    'max_value' => S::num(0)->describe('Fixed 100% value when there is no max column.'),
                    'label_field' => P::column(),
                    'label' => S::str(80),
                    'format' => P::format(),
                    'thresholds' => S::arr(S::obj(['at' => S::num(0, 1), 'tone' => P::tone()], ['at', 'tone']), 4)
                        ->describe('Ratio thresholds (0–1) that change the bar tone.'),
                    'limit' => S::int(1, 50),
                ], ['value']),
                binding: 'required',
                columnTypes: self::NUMERIC,
                layout: ['default_span' => 6, 'min_span' => 3]),

            new C('progress_ring', 'metric', 'Circular progress',
                'A ring showing a ratio (e.g. occupancy %) with the figure in the centre.',
                P::obj([
                    'value' => P::column(),
                    'max' => P::column(),
                    'max_value' => S::num(0),
                    'label' => S::str(60),
                    'format' => P::format(),
                    'tone' => P::tone(),
                    'row' => P::rowSelector(),
                ], ['value']),
                binding: 'required',
                columnTypes: self::NUMERIC,
                layout: ['default_span' => 3, 'min_span' => 2]),

            new C('gauge', 'metric', 'Gauge',
                'A semicircular gauge with coloured bands for a single figure against a scale.',
                P::obj([
                    'value' => P::column(),
                    'min_value' => S::num(),
                    'max_value' => S::num(),
                    'max' => P::column(),
                    'label' => S::str(60),
                    'format' => P::format(),
                    'bands' => S::arr(S::obj(['to' => S::num(), 'tone' => P::tone()], ['to', 'tone']), 5),
                    'row' => P::rowSelector(),
                ], ['value']),
                binding: 'required',
                columnTypes: self::NUMERIC,
                layout: ['default_span' => 4, 'min_span' => 3]),

            new C('target_vs_actual', 'metric', 'Target versus actual',
                'Bullet bars comparing actual to target for each row (e.g. collected vs invoiced per building).',
                P::obj([
                    'label_field' => P::column(),
                    'actual' => P::column(),
                    'target' => P::column(),
                    'format' => P::format(),
                    'actual_label' => S::str(40),
                    'target_label' => S::str(40),
                    'limit' => S::int(1, 30),
                ], ['label_field', 'actual', 'target']),
                binding: 'required',
                columnTypes: self::NUMERIC,
                layout: ['default_span' => 6, 'min_span' => 4]),

            new C('sparkline', 'metric', 'Sparkline',
                'A tiny trend line with the latest value, for inline context.',
                P::obj([
                    'x' => P::column(),
                    'y' => P::column(),
                    'label' => S::str(60),
                    'format' => P::format(),
                    'tone' => P::tone(),
                    'area' => S::bool(),
                ], ['y']),
                binding: 'required',
                columnTypes: self::NUMERIC,
                layout: ['default_span' => 3, 'min_span' => 2]),

            new C('ranking_indicator', 'metric', 'Ranking indicator',
                'Shows "#3 of 12" style position with a mini scale.',
                P::obj([
                    'rank' => P::column(),
                    'total' => P::column(),
                    'label' => S::str(80),
                    'row' => P::rowSelector(),
                ], ['rank', 'total']),
                binding: 'required',
                columnTypes: ['integer'],
                layout: ['default_span' => 3, 'min_span' => 2]),

            new C('big_number', 'metric', 'Large numerical statement',
                'One very large figure with a short context line — the hero of a slide or report opening.',
                P::obj([
                    'value' => P::column(),
                    'label' => S::str(120),
                    'context' => S::str(240),
                    'format' => P::format(),
                    'compare' => P::column(),
                    'tone_rule' => P::toneRule(),
                    'row' => P::rowSelector(),
                    'animate' => S::bool(),
                    'align' => S::enum(['start', 'center']),
                ], ['value', 'label']),
                binding: 'required',
                columnTypes: self::NUMERIC,
                layout: ['default_span' => 6, 'min_span' => 3, 'min_frame' => ['w' => 0.22, 'h' => 0.18]]),
        ];
    }
}
