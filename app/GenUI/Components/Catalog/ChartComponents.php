<?php

namespace App\GenUI\Components\Catalog;

use App\GenUI\Components\ComponentSpec as C;
use App\GenUI\Components\Props as P;
use App\GenUI\Schema\S;

final class ChartComponents
{
    private const NUMERIC = ['integer', 'decimal', 'money', 'percent'];

    /** @return list<C> */
    public static function specs(): array
    {
        $common = P::chartCommon();
        $xy = $common + [
            'x' => P::column('Category / time column for the x axis'),
            'y' => P::column('Single value column (shorthand for one series)'),
            'series' => P::series(),
            'reference_lines' => P::referenceLines(),
        ];
        $layout = ['default_span' => 6, 'min_span' => 4, 'min_height' => 'm', 'min_frame' => ['w' => 0.3, 'h' => 0.3]];
        $print = ['keep_together' => true, 'behavior' => 'vector'];
        $chart = fn (string $type, string $label, string $desc, array $props, array $required, ?string $useWhen = null, array $roles = [], ?array $lay = null) => new C(
            $type, 'chart', $label, $desc, P::obj($props, $required),
            binding: 'required', dataRoles: $roles, columnTypes: self::NUMERIC,
            layout: $lay ?? $layout, print: $print,
            interactions: ['tooltip', 'legend_toggle', 'highlight', 'drill'],
            a11y: 'Each chart carries a generated text summary and a data-table fallback.',
            useWhen: $useWhen,
        );

        return [
            $chart('line_chart', 'Line chart', 'Trends over time for one or more series.',
                $xy + ['smooth' => S::bool(), 'markers' => S::bool(), 'zoom' => S::bool()], ['x'],
                'Time series, trends.', ['x' => 'time/category', 'series[].key' => 'values']),
            $chart('area_chart', 'Area chart', 'Trend with emphasised volume; stacked for composition over time.',
                $xy + ['stacked' => S::bool(), 'smooth' => S::bool()], ['x'],
                'Volume over time, cumulative composition.'),
            $chart('bar_chart', 'Bar chart', 'Compare values across categories. Bars always start at zero.',
                $xy + ['horizontal' => S::bool(), 'stacked' => S::bool()], ['x'],
                'Category comparison.'),
            $chart('horizontal_bar_chart', 'Horizontal bar chart', 'Bar chart with long category labels on the vertical axis; ideal for rankings.',
                $xy + ['stacked' => S::bool()], ['x'], 'Rankings, long labels.'),
            $chart('grouped_bar_chart', 'Grouped bar chart', 'Several series side by side per category (e.g. income vs expenses per month).',
                $xy + ['horizontal' => S::bool()], ['x', 'series'], 'Comparing 2–4 measures per category.'),
            $chart('stacked_bar_chart', 'Stacked bar chart', 'Parts of a whole per category; set percent=true for 100% stacks.',
                $xy + ['horizontal' => S::bool(), 'percent' => S::bool()], ['x', 'series'], 'Composition per category.'),
            $chart('combination_chart', 'Combination chart', 'Bars and lines together, optionally on two axes (e.g. revenue bars + margin % line).',
                $xy, ['x', 'series'], 'Two related measures with different scales.'),
            $chart('pie_chart', 'Pie chart', 'Part-to-whole for ≤ 6 categories.',
                $common + ['category' => P::column(), 'value' => P::column(), 'other_label' => S::str(40)], ['category', 'value'],
                'Share of a total with few categories.'),
            $chart('donut_chart', 'Donut chart', 'Part-to-whole with the total (or a label) in the centre.',
                $common + ['category' => P::column(), 'value' => P::column(), 'center_label' => S::str(40), 'other_label' => S::str(40)], ['category', 'value'],
                'Share of a total; status mixes.'),
            $chart('scatter_plot', 'Scatter plot', 'Relationship between two measures; one dot per row.',
                $common + ['x' => P::column(), 'y' => P::column(), 'category' => P::column(), 'label' => P::column(),
                    'x_format' => P::format(), 'trend_line' => S::bool()], ['x', 'y'], 'Correlation.'),
            $chart('bubble_chart', 'Bubble chart', 'Scatter with a third measure as bubble size.',
                $common + ['x' => P::column(), 'y' => P::column(), 'size' => P::column(), 'category' => P::column(), 'label' => P::column(),
                    'x_format' => P::format()], ['x', 'y', 'size'], 'Three measures per entity.'),
            $chart('radar_chart', 'Radar chart', 'Performance across 3–10 dimensions; rows are dimensions, series are entities.',
                $common + ['dimension' => P::column(), 'series' => P::series(), 'max_value' => S::num(0)], ['dimension', 'series'],
                'Multi-dimensional profile.'),
            $chart('heatmap', 'Heatmap', 'Intensity by two categories (e.g. building × month).',
                $common + ['x' => P::column(), 'y' => P::column(), 'value' => P::column()], ['x', 'y', 'value'],
                'Density, intensity, patterns.', [], ['default_span' => 8, 'min_span' => 6, 'min_height' => 'm']),
            $chart('calendar_heatmap', 'Calendar heatmap', 'Daily values laid out on a calendar.',
                $common + ['date' => P::column(), 'value' => P::column(), 'year' => S::int(2000, 2100)], ['date', 'value'],
                'Daily activity patterns.', [], ['default_span' => 12, 'min_span' => 8]),
            $chart('waterfall_chart', 'Waterfall chart', 'How a starting value moves to an ending value through positive and negative contributions.',
                $common + ['category' => P::column(), 'value' => P::column(), 'show_total' => S::bool(), 'total_label' => S::str(40)], ['category', 'value'],
                'Profit bridges, variance walks.'),
            $chart('funnel_chart', 'Funnel chart', 'Stage-by-stage drop-off.',
                $common + ['stage' => P::column(), 'value' => P::column()], ['stage', 'value'], 'Pipelines, conversion.'),
            $chart('treemap', 'Treemap', 'Hierarchical part-to-whole as nested rectangles.',
                $common + ['path' => S::arr(P::column(), 4)->min(1), 'value' => P::column()], ['path', 'value'],
                'Hierarchies with sizes.'),
            $chart('sunburst_chart', 'Sunburst chart', 'Hierarchical part-to-whole as rings.',
                $common + ['path' => S::arr(P::column(), 4)->min(1), 'value' => P::column()], ['path', 'value'],
                'Hierarchies with 2–3 levels.'),
            $chart('histogram', 'Histogram', 'Distribution of one measure across bins.',
                $common + ['value' => P::column(), 'bins' => S::int(3, 40)], ['value'], 'Distributions.'),
            $chart('box_plot', 'Box plot', 'Spread (min, quartiles, max) of a measure per group.',
                $common + ['group' => P::column(), 'value' => P::column()], ['value'], 'Comparing distributions.'),
            $chart('pareto_chart', 'Pareto chart', 'Sorted bars with a cumulative-percentage line (80/20 analysis).',
                $common + ['category' => P::column(), 'value' => P::column()], ['category', 'value'], 'Finding the vital few.'),
            $chart('candlestick_chart', 'Candlestick chart', 'Open/high/low/close per period.',
                $common + ['x' => P::column(), 'open' => P::column(), 'close' => P::column(), 'low' => P::column(), 'high' => P::column()],
                ['x', 'open', 'close', 'low', 'high'], 'Price-like ranges per period.'),
            $chart('small_multiples', 'Small multiples', 'The same small chart repeated per facet (e.g. one trend per building).',
                $common + ['facet' => P::column(), 'x' => P::column(), 'y' => P::column(), 'chart' => S::enum(['line', 'bar', 'area']),
                    'columns' => S::int(2, 6), 'shared_scale' => S::bool()], ['facet', 'x', 'y'], 'Comparing many entities’ shapes.',
                [], ['default_span' => 12, 'min_span' => 8]),
            $chart('sankey_diagram', 'Sankey diagram', 'Flows between stages (source → target with value).',
                $common + ['source' => P::column(), 'target' => P::column(), 'value' => P::column()], ['source', 'target', 'value'],
                'Money or volume flows.', [], ['default_span' => 12, 'min_span' => 8]),
        ];
    }
}
