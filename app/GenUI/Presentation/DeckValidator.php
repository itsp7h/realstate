<?php

namespace App\GenUI\Presentation;

use App\GenUI\Components\ComponentRegistry;
use App\GenUI\Data\DatasetRegistry;
use App\GenUI\Data\TransformEngine;
use App\GenUI\Definition\DefinitionValidator;
use App\GenUI\Definition\Normalizer;
use App\GenUI\Definition\Schemas;
use App\GenUI\Definition\ValidationResult;
use App\GenUI\Schema\Errors;
use App\Models\User;

/** Validates Universal Presentation Definitions: structure, components, data and slide geometry. */
class DeckValidator extends DefinitionValidator
{
    public function __construct(
        ComponentRegistry $components,
        DatasetRegistry $datasets,
        TransformEngine $transforms,
        Normalizer $normalizer,
        private SlideLayoutValidator $layout,
    ) {
        parent::__construct($components, $datasets, $transforms, $normalizer);
    }

    public function validateDeck(mixed $input, ?User $user = null): ValidationResult
    {
        $errors = new Errors;
        if (! $this->checkSize($input, $errors)) {
            return new ValidationResult(is_array($input) ? $input : [], $errors);
        }
        if (! is_array($input) || array_is_list($input)) {
            $errors->add('$', 'type', 'definition must be a JSON object');

            return new ValidationResult([], $errors);
        }

        $def = $this->normalise($input, $errors);
        $def = Schemas::deck()->validate($def, '', $errors);
        if (! isset($def['meta']['title'])) {
            $errors->add('meta.title', 'required', 'is required');
        }

        $bindingColumns = $this->validateBindings($def['data'] ?? [], $user, $errors, 'data');
        $ratio = $def['settings']['aspect_ratio'] ?? '16:9';

        $slideIds = [];
        $components = 0;
        $words = 0;
        $types = [];
        foreach ($def['slides'] ?? [] as $s => $slide) {
            if (! is_array($slide)) {
                continue;
            }
            $sp = "slides[{$s}]";
            $sid = $slide['id'] ?? null;
            if ($sid !== null) {
                if (isset($slideIds[$sid])) {
                    $errors->add("{$sp}.id", 'duplicate_id', "slide id \"{$sid}\" is used more than once");
                }
                $slideIds[$sid] = true;
            }
            $elementIds = [];
            foreach ($slide['elements'] ?? [] as $e => $el) {
                if (! is_array($el)) {
                    continue;
                }
                $ep = "{$sp}.elements[{$e}]";
                if (isset($el['id'], $elementIds[$el['id']])) {
                    $errors->add("{$ep}.id", 'duplicate_id', "element id \"{$el['id']}\" is used twice on this slide");
                }
                $elementIds[$el['id'] ?? ''] = true;
                $components++;
                $types[] = (string) ($el['type'] ?? '');
                $this->validateComponent($el, $ep, 'slide', $bindingColumns, $def, $errors);
            }
            $stats = $this->layout->check($slide, $sp, $ratio, $errors);
            $words += $stats['visible_words'];
        }

        if ($components > (int) config('genui.limits.max_slides', 60) * (int) config('genui.limits.max_elements_per_slide', 30)) {
            $errors->add('slides', 'too_many_components', 'too many elements in this deck');
        }
        $this->variationWarnings($def, $errors);

        return new ValidationResult($def, $errors, $bindingColumns, [
            'slides' => count($def['slides'] ?? []),
            'elements' => $components,
            'visible_words' => $words,
            'bindings' => count($def['data'] ?? []),
            'types' => array_count_values($types),
        ]);
    }

    private function normalise(array $def, Errors $errors): array
    {
        if (! isset($def['schema_version'])) {
            $def['schema_version'] = Schemas::VERSION;
            $errors->warn('schema_version', 'defaulted', 'assumed schema_version "'.Schemas::VERSION.'"');
        }
        $def['kind'] = 'deck';
        if (isset($def['title']) && is_string($def['title'])) {
            $def['meta'] = is_array($def['meta'] ?? null) ? $def['meta'] : [];
            $def['meta']['title'] ??= $def['title'];
            unset($def['title']);
        }
        // Spec-style top-level fields map into meta/settings/design.
        foreach (['audience', 'purpose', 'language', 'tone'] as $k) {
            if (isset($def[$k]) && is_string($def[$k])) {
                $def['meta'][$k] ??= $def[$k];
                unset($def[$k]);
            }
        }
        foreach (['aspect_ratio', 'target_duration_minutes'] as $k) {
            if (isset($def[$k])) {
                $def['settings'][$k] ??= $def[$k];
                unset($def[$k]);
            }
        }
        if (isset($def['design']['visual_density']) && ! isset($def['design']['density'])) {
            $def['design']['density'] = $def['design']['visual_density'];
        }
        unset($def['design']['visual_density']);

        $n = 0;
        foreach ($def['slides'] ?? [] as $i => $slide) {
            if (! is_array($slide)) {
                continue;
            }
            if (! isset($slide['id'])) {
                $def['slides'][$i]['id'] = 'slide-'.($i + 1);
                $n++;
            }
            if (isset($slide['components']) && ! isset($slide['elements'])) {
                $def['slides'][$i]['elements'] = $slide['components'];
                unset($def['slides'][$i]['components']);
            }
            $slide['layout'] = is_array($slide['layout'] ?? null) ? $slide['layout'] : ['type' => 'freeform'];
            $def['slides'][$i]['layout'] = $slide['layout'] + ['type' => 'freeform'];
            foreach ($def['slides'][$i]['elements'] ?? [] as $e => $el) {
                if (is_array($el) && ! isset($el['id'])) {
                    $def['slides'][$i]['elements'][$e]['id'] = ($el['type'] ?? 'el').'-'.($e + 1);
                    $n++;
                }
                if (is_array($el) && isset($el['position']) && ! isset($el['frame'])) {
                    $pos = $el['position'];
                    $def['slides'][$i]['elements'][$e]['frame'] = [
                        'x' => $pos['x'] ?? 0, 'y' => $pos['y'] ?? 0,
                        'w' => $pos['w'] ?? $pos['width'] ?? 1, 'h' => $pos['h'] ?? $pos['height'] ?? 1,
                    ];
                    unset($def['slides'][$i]['elements'][$e]['position']);
                }
            }
        }
        if ($n > 0) {
            $errors->warn('slides', 'ids_assigned', "{$n} slide(s)/element(s) had no id and were given one");
        }

        return $def;
    }

    private function variationWarnings(array $def, Errors $errors): void
    {
        $signatures = [];
        foreach ($def['slides'] ?? [] as $slide) {
            $types = array_map(fn ($e) => $e['type'] ?? '', $slide['elements'] ?? []);
            sort($types);
            $signatures[] = implode('+', $types);
        }
        $counts = array_count_values(array_filter($signatures));
        foreach ($counts as $sig => $n) {
            if ($n >= 4 && count($signatures) >= 6) {
                $errors->warn('slides', 'repetitive_layout', "{$n} slides share the same composition ({$sig})",
                    'Vary composition: a big number, a full-bleed chart, a statement, a comparison.');
            }
        }
    }
}
