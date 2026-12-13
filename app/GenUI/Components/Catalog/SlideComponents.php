<?php

namespace App\GenUI\Components\Catalog;

use App\GenUI\Components\ComponentSpec as C;
use App\GenUI\Components\Props as P;
use App\GenUI\Schema\S;

/** Presentation-first primitives (§45). Most report components also work on slides. */
final class SlideComponents
{
    /** @return list<C> */
    public static function specs(): array
    {
        $slide = ['slide'];

        return [
            new C('presentation_title', 'narrative', 'Presentation title',
                'The opening title block: eyebrow, title, subtitle, presenter and date line.',
                P::obj([
                    'title' => S::str(140), 'subtitle' => S::str(220), 'eyebrow' => S::str(60),
                    'presenter' => S::str(80), 'date_label' => S::str(40), 'align' => S::enum(['start', 'center']),
                ], ['title']),
                contexts: $slide, layout: ['min_frame' => ['w' => 0.4, 'h' => 0.2]]),

            new C('section_intro', 'narrative', 'Section introduction',
                'A chapter opener: large number, title and one-line promise of what follows.',
                P::obj(['number' => S::str(6), 'title' => S::str(120), 'subtitle' => S::str(220)], ['title']),
                contexts: $slide, layout: ['min_frame' => ['w' => 0.4, 'h' => 0.2]]),

            new C('statement', 'narrative', 'Statement / key message',
                'One sentence that carries the slide. Optional emphasised words are rendered in the accent colour.',
                P::obj([
                    'text' => S::str(280), 'emphasis' => S::arr(S::str(60), 6), 'size' => S::enum(['m', 'l', 'xl']),
                    'attribution' => S::str(120), 'align' => S::enum(['start', 'center']),
                ], ['text']),
                layout: ['default_span' => 12, 'min_frame' => ['w' => 0.2, 'h' => 0.1]]),

            new C('agenda', 'narrative', 'Agenda',
                'Numbered list of the sections ahead, with the current one optionally highlighted.',
                P::obj([
                    'items' => S::arr(S::obj(['label' => S::str(80), 'detail' => S::str(140)], ['label']), 8)->min(1),
                    'current' => S::int(0, 7),
                ], ['items']),
                contexts: $slide, layout: ['min_frame' => ['w' => 0.35, 'h' => 0.35]]),

            new C('call_to_action', 'narrative', 'Call to action / next steps',
                'Decisions or actions requested, each with owner and timing.',
                P::obj([
                    'headline' => S::str(160),
                    'actions' => S::arr(S::obj(['label' => S::str(120), 'detail' => S::str(220), 'owner' => S::str(60), 'due' => S::str(40)], ['label']), 6)->min(1),
                ], ['actions']),
                layout: ['default_span' => 12, 'min_frame' => ['w' => 0.4, 'h' => 0.3]]),

            new C('icon_features', 'visual', 'Icon-based illustration',
                'Two to six icon + title + sentence items, in a row, grid or list.',
                P::obj([
                    'items' => S::arr(S::obj(['icon' => P::icon(), 'title' => S::str(80), 'text' => S::str(240), 'tone' => P::tone()], ['icon', 'title']), 6)->min(1),
                    'arrangement' => S::enum(['row', 'grid', 'list']),
                ], ['items']),
                layout: ['default_span' => 12, 'min_frame' => ['w' => 0.4, 'h' => 0.25]]),

            new C('before_after', 'visual', 'Before-and-after comparison',
                'Two panels contrasting a past and future (or problem and solution) state.',
                P::obj([
                    'before' => S::obj(['label' => S::str(40), 'title' => S::str(100), 'points' => S::arr(S::str(160), 6)], ['title']),
                    'after' => S::obj(['label' => S::str(40), 'title' => S::str(100), 'points' => S::arr(S::str(160), 6)], ['title']),
                ], ['before', 'after']),
                layout: ['default_span' => 12, 'min_frame' => ['w' => 0.5, 'h' => 0.35]]),

            new C('text_block', 'primitive', 'Text block',
                'Free text positioned on a slide. Same light markup as rich_text.',
                P::obj([
                    'text' => S::text(1200), 'size' => S::enum(['xs', 's', 'm', 'l', 'xl', 'display']),
                    'weight' => S::enum(['regular', 'medium', 'bold']), 'align' => S::enum(['start', 'center', 'end']),
                    'tone' => P::tone(), 'font' => S::enum(['display', 'body', 'mono']), 'valign' => S::enum(['top', 'middle', 'bottom']),
                ], ['text']),
                contexts: $slide),

            new C('shape', 'primitive', 'Shape',
                'Declarative vector shape for composition: rectangle, rounded rectangle, ellipse, line, arrow, chevron, triangle.',
                P::obj([
                    'shape' => S::enum(['rect', 'rounded', 'ellipse', 'line', 'arrow', 'chevron', 'triangle']),
                    'fill' => S::enum(['none', 'accent', 'accent_soft', 'surface', 'muted', 'ink', 'positive', 'negative', 'warning', 'info']),
                    'stroke' => S::enum(['none', 'accent', 'muted', 'ink', 'surface']),
                    'stroke_width' => S::int(0, 12), 'opacity' => S::num(0.05, 1), 'rotation' => S::int(-180, 180),
                    'label' => S::str(80),
                ], ['shape']),
                contexts: $slide),

            new C('connector', 'primitive', 'Connector',
                'A line or arrow between two other elements on the same slide.',
                P::obj([
                    'from' => S::id(), 'to' => S::id(), 'route' => S::enum(['straight', 'elbow']),
                    'arrow' => S::enum(['end', 'both', 'none']), 'label' => S::str(40), 'tone' => P::tone(),
                ], ['from', 'to']),
                contexts: $slide),

            new C('icon', 'primitive', 'Icon',
                'A single icon, optionally in a tinted badge.',
                P::obj(['name' => P::icon(), 'tone' => P::tone(), 'badge' => S::bool()], ['name']),
                contexts: $slide),

            new C('source_note', 'narrative', 'Source reference',
                'Small footnote naming the data source and snapshot time of the slide’s bindings.',
                P::obj(['text' => S::str(240), 'bindings' => S::arr(S::id(), 8)]),
                contexts: $slide),
        ];
    }
}
