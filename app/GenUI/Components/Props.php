<?php

namespace App\GenUI\Components;

use App\GenUI\Schema\ColumnNode;
use App\GenUI\Schema\Node;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\GenUI\Schema\VocabularyNode;
use App\GenUI\Vocabulary;

/** Reusable prop fragments, so every chart spells "format" and "tone" the same way. */
final class Props
{
    public static function column(string $what = 'Column key in the bound dataset'): Node
    {
        return (new ColumnNode)->describe($what);
    }

    public static function format(): Node
    {
        return S::enum(Vocabulary::NUMBER_FORMATS)->describe('How numbers are formatted. "money" uses the report currency and precision.');
    }

    public static function tone(): Node
    {
        return S::enum(Vocabulary::TONES);
    }

    public static function icon(): Node
    {
        return (new VocabularyNode('icons', Vocabulary::ICONS))->describe('Icon name from the "icons" vocabulary in capabilities.');
    }

    public static function height(): Node
    {
        return S::enum(['xs', 's', 'm', 'l', 'xl'])->describe('Visual height of the plot area.');
    }

    public static function toneRule(): Node
    {
        return S::enum(['higher_is_better', 'lower_is_better', 'neutral'])
            ->describe('Decides whether an increase is coloured positive or negative.');
    }

    /** Pick one row from a multi-row binding: {"index": 0} or {"column": "building", "equals": "MP2"}. */
    public static function rowSelector(): Node
    {
        return S::obj([
            'index' => S::int(0, 10000),
            'column' => self::column(),
            'equals' => S::scalar(200),
        ])->describe('Which row of the bound data to read. Default: the first row.');
    }

    public static function series(): Node
    {
        return S::arr(S::obj([
            'key' => self::column('Column holding the values of this series'),
            'label' => S::str(80),
            'kind' => S::enum(['bar', 'line', 'area'])->describe('Only for combination charts.'),
            'axis' => S::enum(['primary', 'secondary']),
            'tone' => self::tone(),
            'dashed' => S::bool(),
        ], ['key']), 12)->min(1);
    }

    public static function referenceLines(): Node
    {
        return S::arr(S::obj([
            'value' => S::num(),
            'label' => S::str(60),
            'tone' => self::tone(),
        ], ['value']), 4)->describe('Horizontal guides (targets, thresholds). Values are parameters, not data.');
    }

    /** @return array<string, Node> */
    public static function chartCommon(): array
    {
        return [
            'format' => self::format(),
            'height' => self::height(),
            'show_legend' => S::bool(),
            'show_labels' => S::bool()->describe('Print values on the marks.'),
            'show_grid' => S::bool(),
            'x_label' => S::str(60),
            'y_label' => S::str(60),
            'sort' => S::enum(['none', 'asc', 'desc']),
            'limit' => S::int(1, 500)->describe('Show only the first N categories after sorting.'),
            'highlight' => S::arr(S::scalar(120), 20)->describe('Category values to emphasise; others are muted.'),
            'palette' => S::enum(['categorical', 'sequential', 'diverging', 'tonal'])->describe('Colour strategy.'),
            'caption' => S::str(300)->describe('Takeaway sentence shown under the chart.'),
        ];
    }

    /** @param array<string, Node> $props */
    public static function obj(array $props, array $required = []): ObjectNode
    {
        return S::obj($props, $required);
    }

    /** Literal text items for diagram-like components (wording, not figures). */
    public static function textItems(array $extra = [], int $max = 20): Node
    {
        return S::arr(S::obj(array_merge([
            'id' => S::id(),
            'title' => S::str(120),
            'text' => S::text(400),
            'icon' => self::icon(),
            'tone' => self::tone(),
        ], $extra), ['title']), $max);
    }
}
