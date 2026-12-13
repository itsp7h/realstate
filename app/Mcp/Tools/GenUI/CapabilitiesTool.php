<?php

namespace App\Mcp\Tools\GenUI;

use App\GenUI\Capabilities;
use App\GenUI\Components\ComponentRegistry;
use App\GenUI\Data\DatasetRegistry;
use App\GenUI\Definition\Schemas;
use App\GenUI\Display\DisplayService;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\GenUI\Settings;
use App\GenUI\Tts\TtsManager;
use App\GenUI\Vocabulary;
use App\Models\GenUI\Display;
use App\Models\User;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('genui_capabilities')]
#[IsReadOnly]
#[Description(<<<'TXT'
START HERE. Returns what GenUI can do for you right now, in compact form: schema versions, limits, design vocabularies (profiles, accents, tones, number formats, icons…), the component catalog (one line per component), the datasets you may read, your connected displays, and which export formats are actually available on this server. Ask only for the sections you need.
Workflow: genui_capabilities → genui_datasets / genui_query_data (analyse real data) → genui_component_specs (exact props for the components you will use) → genui_present (report or deck) → genui_update for follow-ups → genui_export.
TXT)]
class CapabilitiesTool extends GenUITool
{
    private const SECTIONS = ['overview', 'vocabularies', 'components', 'datasets', 'displays', 'formats', 'narration'];

    protected function input(): ObjectNode
    {
        return S::obj([
            'sections' => S::arr(S::enum(self::SECTIONS), 7)->describe('Default: overview, components, datasets, displays.'),
            'context' => S::enum(['report', 'slide'])->describe('Filter the component catalog to report or slide components.'),
        ]);
    }

    protected function run(array $args, User $user): array
    {
        $sections = $args['sections'] ?? ['overview', 'components', 'datasets', 'displays'];
        $settings = app(Settings::class);
        $out = [];

        if (in_array('overview', $sections, true)) {
            $out['overview'] = [
                'engine' => 'TAKEONE GenUI',
                'schema_versions' => Schemas::SUPPORTED_VERSIONS,
                'document_kinds' => ['report' => 'Universal Report Definition (dashboard modal + A4)', 'deck' => 'Universal Presentation Definition (slides, notes, narration)'],
                'principles' => [
                    'Figures shown by components must come from data bindings (datasets or inline). Inline data is marked "AI-supplied, unverified".',
                    'Definitions are declarative JSON only: no HTML, CSS, JS or SQL. Unknown keys are errors.',
                    'Give every component a stable id; follow-up edits target ids.',
                    'Every tool result reports the true delivery state; "rendered" means the browser confirmed it.',
                ],
                'limits' => array_intersect_key(config('genui.limits'), array_flip(['max_definition_bytes', 'max_components', 'max_depth', 'max_bindings', 'max_inline_rows', 'max_slides', 'max_elements_per_slide'])),
                'presentations_enabled' => (bool) $settings->get('presentations_enabled', true),
                'narration_enabled' => (bool) $settings->get('narration_enabled', true),
                'you' => ['name' => $user->name, 'role' => $user->role],
                'locale_defaults' => ['currency' => 'BHD', 'money_precision' => 3, 'timezone' => config('app.timezone'), 'languages' => Vocabulary::LOCALES],
            ];
        }
        if (in_array('vocabularies', $sections, true)) {
            $out['vocabularies'] = [
                'report_profiles' => Vocabulary::REPORT_PROFILES,
                'deck_profiles' => Vocabulary::DECK_PROFILES,
                'accents' => Vocabulary::ACCENTS,
                'tones' => Vocabulary::TONES,
                'surfaces' => Vocabulary::SURFACES,
                'number_formats' => Vocabulary::NUMBER_FORMATS,
                'entrances' => Vocabulary::ENTRANCES,
                'animation_profiles' => Vocabulary::ANIMATION_PROFILES,
                'transitions' => Vocabulary::TRANSITIONS,
                'aspect_ratios' => Vocabulary::ASPECT_RATIOS,
                'gaps' => Vocabulary::GAPS,
                'icons' => Vocabulary::ICONS,
            ];
        }
        if (in_array('components', $sections, true)) {
            $disabled = (array) $settings->get('disabled_component_categories', []);
            $catalog = app(ComponentRegistry::class)->catalog($args['context'] ?? null);
            $out['components'] = array_map(fn (array $list) => array_map(fn ($c) => "{$c['type']}: {$c['description']}".($c['data_binding'] === 'required' ? ' [needs data_ref]' : ''), $list),
                array_diff_key($catalog, array_flip($disabled)));
        }
        if (in_array('datasets', $sections, true)) {
            $out['datasets'] = array_values(array_map(fn ($d) => ['key' => $d->key(), 'title' => $d->title(), 'description' => $d->description()],
                app(DatasetRegistry::class)->forUser($user)));
        }
        if (in_array('displays', $sections, true)) {
            $out['displays'] = array_map(fn (Display $d) => $d->summary(), app(DisplayService::class)->online($user));
            if ($out['displays'] === []) {
                $out['displays_hint'] = 'No display is connected. Ask the user to open the application in a browser; it registers automatically.';
            }
        }
        if (in_array('formats', $sections, true)) {
            $out['export_formats'] = app(Capabilities::class)->formats();
        }
        if (in_array('narration', $sections, true)) {
            $tts = app(TtsManager::class);
            $out['narration'] = [
                'providers' => $tts->availableProviders(),
                'voices' => $tts->voices(),
                'note' => $tts->availableProviders() === []
                    ? 'No text-to-speech engine is installed: scripts, notes and subtitles work; audio does not.'
                    : 'Voices are local; dialect labels come from the voice metadata and are not a guarantee of dialect quality.',
            ];
        }

        return $out;
    }
}
