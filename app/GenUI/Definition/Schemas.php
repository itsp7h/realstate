<?php

namespace App\GenUI\Definition;

use App\GenUI\Components\Props;
use App\GenUI\Data\Column;
use App\GenUI\Data\TransformEngine;
use App\GenUI\Schema\LazyNode;
use App\GenUI\Schema\Node;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\GenUI\Vocabulary;

/**
 * Structural schemas for the Universal Report Definition (URD) and the
 * Universal Presentation Definition (UPD). Component props are validated in
 * a second, semantic pass against the component registry, so these schemas
 * stay readable and an AI can fetch them cheaply.
 */
final class Schemas
{
    public const VERSION = '1.0';

    public const SUPPORTED_VERSIONS = ['1.0'];

    public const CONTAINERS = ['section', 'stack', 'grid', 'tabs'];

    public static function meta(): ObjectNode
    {
        return S::obj([
            'title' => S::str(160)->min(1),
            'subtitle' => S::str(240),
            'description' => S::text(1000),
            'purpose' => S::str(160),
            'domain' => S::str(60),
            'audience' => S::str(80),
            'tone' => S::str(60),
            'language' => S::enum(Vocabulary::LOCALES),
            'locale' => S::enum(Vocabulary::LOCALES),
            'currency' => S::str(3)->pattern('/^[A-Z]{3}$/'),
            'timezone' => S::str(64),
            'confidentiality' => S::enum(Vocabulary::CONFIDENTIALITY),
            'tags' => S::arr(S::str(40), 12),
            'period_label' => S::str(80)->describe('Human date range, e.g. "Jan–Nov 2026". Shown in headers.'),
        ], ['title']);
    }

    public static function binding(): ObjectNode
    {
        $inlineColumn = S::obj([
            'key' => Props::column(),
            'label' => S::str(60),
            'type' => S::enum(Column::TYPES),
            'unit' => S::str(12),
            'currency' => S::str(3),
            'precision' => S::int(0, 6),
        ], ['key']);

        return S::obj([
            'dataset' => S::str(80)->pattern('/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/')->describe('Dataset key from the dataset catalog.'),
            'params' => S::obj()->allowAdditional()->describe('Dataset parameters (validated against the dataset).'),
            'transform' => TransformEngine::schema(),
            'inline' => S::obj([
                'columns' => S::arr($inlineColumn, 30)->min(1),
                'rows' => S::arr(S::obj()->allowAdditional(), (int) config('genui.limits.max_inline_rows', 500)),
            ], ['columns', 'rows'])->describe('Data supplied by the AI itself. Rendered with an "AI-supplied, unverified" marker. Prefer datasets.'),
            'provenance' => S::enum(['ai_supplied', 'user_supplied']),
            'title' => S::str(120),
            'live' => S::bool()->describe('Re-query when underlying records change (default true for datasets).'),
        ]);
    }

    public static function filters(): Node
    {
        return S::arr(S::obj([
            'id' => S::id(),
            'type' => S::enum(['date_range', 'select', 'search', 'toggle', 'year']),
            'label' => S::str(60),
            'targets' => S::arr(S::id(), 24)->min(1)->describe('Binding ids re-queried when this filter changes.'),
            'param' => S::str(40)->describe('Dataset parameter set by the filter (date_range: "from,to" pair of param names).'),
            'default' => S::oneOf(['scalar' => S::scalar(120), 'list' => S::arr(S::scalar(120), 20)], fn ($v) => is_array($v) ? 'list' : 'scalar'),
            'options' => S::arr(S::obj(['value' => S::scalar(120), 'label' => S::str(80)], ['value']), 50),
        ], ['id', 'type', 'targets', 'param']), 8)
            ->describe('Filters YOU set from the chat: the viewer shows no filter controls, only a read-only label of each filter in use. '
                .'Change one with genui_display_control set_filters / clear_filters when the user asks in the chat.');
    }

    public static function span(): Node
    {
        return S::oneOf([
            'int' => S::int(1, 12),
            'responsive' => S::obj(['base' => S::int(1, 12), 'sm' => S::int(1, 12), 'md' => S::int(1, 12), 'lg' => S::int(1, 12), 'xl' => S::int(1, 12)]),
        ], fn ($v) => is_int($v) ? 'int' : (is_array($v) ? 'responsive' : null));
    }

    public static function style(): ObjectNode
    {
        return S::obj([
            'tone' => S::enum(Vocabulary::TONES),
            'emphasis' => S::enum(Vocabulary::EMPHASIS),
            'surface' => S::enum(Vocabulary::SURFACES),
            'align' => S::enum(['start', 'center', 'end']),
            'accent' => S::enum(Vocabulary::ACCENTS),
        ]);
    }

    public static function animation(): ObjectNode
    {
        return S::obj([
            'entrance' => S::enum(Vocabulary::ENTRANCES),
            'order' => S::int(0, 100),
            'delay_ms' => S::int(0, 5000),
            'duration_ms' => S::int(100, 3000),
        ]);
    }

    /** A component node, shared by reports (grid placement) and slides (frame placement). */
    public static function component(string $kind = 'report'): ObjectNode
    {
        $common = [
            'id' => S::id(),
            'type' => S::str(40)->pattern('/^[a-z][a-z0-9_]*$/'),
            'title' => S::str(160),
            'subtitle' => S::str(240),
            'data_ref' => S::id(),
            'props' => S::obj()->allowAdditional(),
            'style' => self::style(),
            'animation' => self::animation(),
            'interactions' => S::obj([
                'drill' => S::obj(['binding' => S::id(), 'param' => S::str(40), 'column' => Props::column(), 'title' => S::str(120)], ['binding', 'param', 'column'])
                    ->describe('Clicking a mark opens a drill-down: re-queries {binding} with {param} = clicked value of {column}.'),
                'cross_filter' => S::bool(),
                'highlight_on_hover' => S::bool(),
            ]),
            'a11y' => S::obj(['summary' => S::str(400), 'label' => S::str(120)]),
            'empty_text' => S::str(160),
        ];

        if ($kind === 'report') {
            $common += [
                'span' => self::span(),
                'row_span' => S::int(1, 4),
                'print' => S::obj([
                    'keep_together' => S::bool(),
                    'page_break_before' => S::bool(),
                    'hide' => S::bool(),
                    'height' => S::enum(['auto', 's', 'm', 'l']),
                    'span' => S::int(1, 12),
                ]),
                'hide_on_mobile' => S::bool(),
            ];
        } else {
            $common += [
                'frame' => S::obj(['x' => S::num(-0.05, 1.05), 'y' => S::num(-0.05, 1.05), 'w' => S::num(0.01, 1.1), 'h' => S::num(0.01, 1.1)], ['x', 'y', 'w', 'h'])
                    ->alias('width', 'w')->alias('height', 'h')
                    ->describe('Normalised position on the slide (0–1 of width/height).'),
                'area' => S::obj(['col' => S::int(1, 12), 'row' => S::int(1, 12), 'col_span' => S::int(1, 12), 'row_span' => S::int(1, 12)], ['col', 'row'])
                    ->describe('Grid placement when the slide layout is a grid.'),
                'z' => S::int(0, 50),
            ];
        }

        $node = S::obj($common, ['id', 'type']);
        if ($kind === 'slide') {
            $node->alias('position', 'frame');
        }

        return $node;
    }

    public static function container(): ObjectNode
    {
        $children = S::arr(new LazyNode(fn () => self::layoutNode(), 'layout_node'), 60);

        return S::obj([
            'id' => S::id(),
            'type' => S::enum(self::CONTAINERS),
            'title' => S::str(160),
            'subtitle' => S::str(240),
            'columns' => S::int(1, 12),
            'direction' => S::enum(['row', 'column']),
            'gap' => S::enum(Vocabulary::GAPS),
            'align' => S::enum(['start', 'center', 'end', 'stretch']),
            'span' => self::span(),
            'style' => self::style(),
            'children' => $children,
            'tabs' => S::arr(S::obj(['label' => S::str(60), 'children' => $children], ['label', 'children']), 8),
            'print' => S::obj(['page_break_before' => S::bool(), 'keep_together' => S::bool(), 'expand_tabs' => S::bool()]),
            'animation' => self::animation(),
        ], ['type']);
    }

    public static function layoutNode(): Node
    {
        return S::oneOf([
            'container' => self::container(),
            'component' => self::component('report'),
        ], fn ($v) => is_array($v) && in_array($v['type'] ?? null, self::CONTAINERS, true) ? 'container' : 'component');
    }

    public static function report(): ObjectNode
    {
        return S::obj([
            'schema_version' => S::enum(self::SUPPORTED_VERSIONS),
            'kind' => S::enum(['report']),
            'id' => S::str(64),
            'meta' => self::meta(),
            'title' => S::str(160)->describe('Shorthand for meta.title.'),
            'presentation' => S::obj([
                'mode' => S::enum(Vocabulary::PRESENTATION_MODES),
                'target' => S::str(64)->describe('Display id or "default". Prefer the display argument of the present tool.'),
                'size' => S::enum(Vocabulary::SIZES),
                'theme' => S::enum(Vocabulary::THEMES),
                'profile' => S::enum(Vocabulary::REPORT_PROFILES),
                'accent' => S::enum(Vocabulary::ACCENTS),
                'animation' => S::enum(Vocabulary::ANIMATION_PROFILES),
                'density' => S::enum(Vocabulary::DENSITY),
                'initial_focus' => S::id(),
            ]),
            'data' => S::map(self::binding(), (int) config('genui.limits.max_bindings', 24)),
            'filters' => self::filters(),
            'layout' => self::container(),
            'components' => S::arr(self::layoutNode(), 80)->describe('Shorthand for a 12-column grid layout.'),
            'print' => S::obj([
                'paper' => S::enum(['A4']),
                'orientation' => S::enum(['portrait', 'landscape', 'auto']),
                'margins' => S::enum(['narrow', 'normal', 'wide']),
                'pagination' => S::enum(['adaptive', 'section_per_page']),
                'cover' => S::bool(),
                'toc' => S::enum(['auto', 'on', 'off']),
                'header' => S::str(120),
                'footer' => S::str(160),
                'page_numbers' => S::bool(),
                'color_mode' => S::enum(['full', 'ink_saver']),
                'preserve_semantic_colors' => S::bool(),
                'watermark' => S::str(40),
                'appendix' => S::arr(S::id(), 30),
            ]),
        ], ['schema_version']);
    }

    public static function slide(): ObjectNode
    {
        $script = S::obj([
            'script' => S::text(4000),
            'status' => S::enum(['draft', 'approved']),
            'pronunciations' => S::arr(S::obj(['text' => S::str(60), 'say' => S::str(120)], ['text', 'say']), 30),
        ], ['script']);

        return S::obj([
            'id' => S::id(),
            'title' => S::str(160),
            'role' => S::enum(['opening', 'agenda', 'section', 'content', 'closing', 'appendix']),
            'layout' => S::obj([
                'type' => S::enum(['freeform', 'grid']),
                'columns' => S::int(1, 12),
                'rows' => S::int(1, 12),
                'gap' => S::enum(Vocabulary::GAPS),
            ], ['type']),
            'background' => S::obj([
                'style' => S::enum(['plain', 'tint', 'inverse', 'accent', 'gradient', 'image']),
                'image' => S::str(80)->pattern('/^[a-z_\-]+:\d+$/'),
                'overlay' => S::enum(['none', 'light', 'dark']),
            ]),
            'elements' => S::arr(self::component('slide'), (int) config('genui.limits.max_elements_per_slide', 30)),
            'transition' => S::enum(Vocabulary::TRANSITIONS),
            'notes' => S::text(4000),
            'narration' => S::map($script, 6),
            'duration_seconds' => S::int(3, 900),
            'hidden' => S::bool(),
            'source' => S::str(240)->describe('Footnote naming sources for this slide.'),
        ], ['id'])->alias('components', 'elements');
    }

    public static function deck(): ObjectNode
    {
        return S::obj([
            'schema_version' => S::enum(self::SUPPORTED_VERSIONS),
            'kind' => S::enum(['deck']),
            'id' => S::str(64),
            'title' => S::str(160),
            'meta' => self::meta(),
            'design' => S::obj([
                'profile' => S::enum(Vocabulary::DECK_PROFILES),
                'accent' => S::enum(Vocabulary::ACCENTS),
                'branding' => S::enum(['organization', 'none']),
                'density' => S::enum(['airy', 'balanced', 'dense']),
                'visual_density' => S::enum(['airy', 'balanced', 'dense']),
                'theme' => S::enum(['light', 'dark', 'auto']),
            ]),
            'settings' => S::obj([
                'aspect_ratio' => S::enum(Vocabulary::ASPECT_RATIOS),
                'target_duration_minutes' => S::int(1, 180),
                'slide_count_preference' => S::int(1, 100),
                'transition' => S::enum(Vocabulary::TRANSITIONS),
                'animation' => S::enum(Vocabulary::ANIMATION_PROFILES),
                'speaking_rate_wpm' => S::int(90, 220),
            ]),
            'data' => S::map(self::binding(), (int) config('genui.limits.max_bindings', 24)),
            'slides' => S::arr(self::slide(), (int) config('genui.limits.max_slides', 60))->min(1),
            'narration' => S::obj([
                'enabled' => S::bool(),
                'languages' => S::arr(S::enum(Vocabulary::LOCALES), 4),
                'style' => S::enum(['executive', 'professional_executive', 'corporate', 'conversational', 'educational', 'technical', 'persuasive', 'documentary', 'formal', 'energetic', 'calm']),
                'voices' => S::map(S::str(80), 6),
                'voice' => S::str(80),
                'audio_format' => S::enum(['mp3', 'wav']),
                'generate_individual_slide_audio' => S::bool(),
                'generate_complete_audio' => S::bool(),
                'generate_subtitles' => S::bool(),
                'subtitles' => S::bool(),
                'pause_between_slides_ms' => S::int(0, 5000),
            ]),
            'exports' => S::obj([
                'pptx' => S::bool(), 'narrated_pptx' => S::bool(), 'pdf' => S::bool(), 'speaker_notes' => S::bool(),
                'audio' => S::bool(), 'subtitles' => S::bool(), 'package' => S::bool(), 'video' => S::bool(),
            ]),
            'data_snapshot_ref' => S::str(80)->describe('Informational; snapshots are created by the server.'),
        ], ['schema_version', 'slides']);
    }
}
