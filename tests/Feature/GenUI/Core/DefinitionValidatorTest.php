<?php

namespace Tests\Feature\GenUI\Core;

use App\GenUI\Components\ComponentRegistry;
use App\GenUI\Definition\DefinitionValidator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GenUI\UsesGenUIFixtures;
use Tests\TestCase;

class DefinitionValidatorTest extends TestCase
{
    use RefreshDatabase, UsesGenUIFixtures;

    private DefinitionValidator $validator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useFixtureDatasets();
        $this->validator = $this->app->make(DefinitionValidator::class);
    }

    private function codes(array $def, ?User $user = null): array
    {
        return array_column($this->validator->validateReport($def, $user)->errors->all(), 'code', 'path');
    }

    public function test_the_spec_style_example_validates_and_normalises(): void
    {
        $result = $this->validator->validateReport($this->sampleReport());

        $this->assertTrue($result->valid(), json_encode($result->errors->all()));
        $def = $result->definition;
        $this->assertSame('Business Performance Analysis', $def['meta']['title']);
        $this->assertSame('grid', $def['layout']['type']);
        $this->assertCount(4, $def['layout']['children']);
        // Regression: "columns: 12" on the root meant "children share the row 12 ways",
        // so every component without a span printed at 1/12 (widened to 4/12) of the page.
        $this->assertArrayNotHasKey('columns', $def['layout']);
        $this->assertSame(4, $result->stats['components']);
        // Grouped binding exposes only grouped + aggregated columns.
        $this->assertSame(['building', 'income', 'expenses'], array_map(fn ($c) => $c->key, $result->bindingColumns['by_building']));
    }

    public function test_unknown_component_type_is_rejected_with_a_suggestion(): void
    {
        $def = $this->sampleReport();
        $def['components'][1]['type'] = 'line_chrt';
        $errors = $this->validator->validateReport($def)->errors->all();

        $this->assertSame('unknown_component', $errors[0]['code']);
        $this->assertStringContainsString('line_chart', $errors[0]['hint']);
    }

    public function test_unknown_keys_are_errors_not_silently_dropped(): void
    {
        $def = $this->sampleReport();
        $def['components'][0]['props']['headlin'] = 'typo';
        $def['presentation']['colour'] = 'red';

        $codes = $this->codes($def);
        $this->assertSame('unknown_property', $codes['layout.children[0].props.headlin'] ?? null);
        $this->assertSame('unknown_property', $codes['presentation.colour'] ?? null);
    }

    public function test_column_references_are_checked_against_the_binding(): void
    {
        $def = $this->sampleReport();
        $def['components'][1]['props']['series'][0]['key'] = 'revenue';
        $def['components'][2]['props']['value'] = 'building';   // string column in a numeric role

        $codes = $this->codes($def);
        $this->assertSame('unknown_column', $codes['layout.children[1].props.series[0].key']);
        $this->assertSame('column_type', $codes['layout.children[2].props.value']);
    }

    public function test_components_that_need_data_must_reference_a_defined_binding(): void
    {
        $def = $this->sampleReport();
        unset($def['components'][1]['data_ref']);
        $def['components'][2]['data_ref'] = 'missing';

        $codes = $this->codes($def);
        $this->assertSame('required', $codes['layout.children[1].data_ref']);
        $this->assertSame('unknown_binding', $codes['layout.children[2].data_ref']);
    }

    public function test_unknown_dataset_and_unauthorised_dataset(): void
    {
        $def = $this->sampleReport();
        $def['data']['monthly']['dataset'] = 'test.monthy';
        $codes = $this->codes($def);
        $this->assertSame('unknown_dataset', $codes['data.monthly.dataset']);

        $maintenance = User::factory()->create(['role' => 'maintenance']);
        $codes = $this->codes($this->sampleReport(), $maintenance);
        $this->assertSame('forbidden', $codes['data.monthly.dataset']);
    }

    public function test_dataset_params_are_validated(): void
    {
        $def = $this->sampleReport();
        $def['data']['monthly']['params'] = ['year' => 1800, 'sql' => 'DROP TABLE users'];

        $codes = $this->codes($def);
        $this->assertSame('minimum', $codes['data.monthly.params.year']);
        $this->assertSame('unknown_property', $codes['data.monthly.params.sql']);
    }

    public function test_inline_data_is_allowed_but_flagged_unverified_and_type_checked(): void
    {
        $def = $this->sampleReport();
        $def['data']['guess'] = ['inline' => [
            'columns' => [['key' => 'label', 'type' => 'string'], ['key' => 'amount', 'type' => 'money']],
            'rows' => [['label' => 'A', 'amount' => '12.5'], ['label' => 'B', 'amount' => 'lots']],
        ]];
        $result = $this->validator->validateReport($def);

        $this->assertSame('type', array_column($result->errors->all(), 'code', 'path')['data.guess.inline.rows[1].amount']);
        $this->assertContains('unverified_data', array_column($result->errors->warnings(), 'code'));
    }

    public function test_malicious_payloads_are_rejected(): void
    {
        $def = $this->sampleReport();
        $def['components'][0]['props']['headline'] = "Hello\x00<script>";
        $def['components'][0]['id'] = '../../etc/passwd';
        $def['data']['monthly']['transform'] = ['filter' => [['column' => 'income; DROP', 'op' => 'eq', 'value' => 1]]];

        $codes = $this->codes($def);
        $this->assertSame('control_chars', $codes['layout.children[0].props.headline']);
        $this->assertSame('pattern', $codes['layout.children[0].id']);
        $atColumn = array_filter($this->validator->validateReport($def)->errors->all(), fn ($e) => $e['path'] === 'data.monthly.transform.filter[0].column');
        $this->assertContains('pattern', array_column($atColumn, 'code'));
    }

    public function test_oversized_definitions_are_rejected_before_deep_validation(): void
    {
        config(['genui.limits.max_definition_bytes' => 2000]);
        $def = $this->sampleReport();
        $def['components'][0]['props']['body'] = str_repeat('x', 3000);

        $this->assertSame(['$' => 'too_large'], $this->codes($def));
    }

    public function test_depth_and_component_limits(): void
    {
        config(['genui.limits.max_components' => 3]);
        $codes = $this->codes($this->sampleReport());
        $this->assertSame('too_many_components', $codes['layout']);

        config(['genui.limits.max_components' => 80, 'genui.limits.max_depth' => 2]);
        $def = $this->sampleReport();
        $def['components'] = [['type' => 'section', 'id' => 'a', 'children' => [['type' => 'stack', 'id' => 'b', 'children' => [$def['components'][0]]]]]];
        $this->assertContains('too_deep', $this->codes($def));
    }

    public function test_duplicate_ids_and_missing_ids(): void
    {
        $def = $this->sampleReport();
        $def['components'][2]['id'] = 'trend';
        $this->assertSame('duplicate_id', $this->codes($def)['layout.children[2].id']);

        $def = $this->sampleReport();
        unset($def['components'][2]['id']);
        $result = $this->validator->validateReport($def);
        $this->assertTrue($result->valid());
        $this->assertSame('donut_chart_1', $result->definition['layout']['children'][2]['id']);
        $this->assertContains('ids_assigned', array_column($result->errors->warnings(), 'code'));
    }

    public function test_filters_must_target_dataset_bindings_and_real_params(): void
    {
        $def = $this->sampleReport(['filters' => [
            ['id' => 'b', 'type' => 'select', 'targets' => ['monthly'], 'param' => 'building'],
            ['id' => 'p', 'type' => 'date_range', 'targets' => ['monthly'], 'param' => 'date_from,date_to'],
        ]]);
        $this->assertTrue($this->validator->validateReport($def)->valid());

        $def['filters'][0]['param'] = 'region';
        $this->assertSame('unknown_param', $this->codes($def)['filters[0].param']);
    }

    public function test_drill_down_must_name_a_real_binding_and_param(): void
    {
        $def = $this->sampleReport();
        $def['data']['detail'] = ['dataset' => 'test.monthly'];
        $def['components'][2]['interactions'] = ['drill' => ['binding' => 'detail', 'param' => 'building', 'column' => 'building']];
        $this->assertTrue($this->validator->validateReport($def)->valid());

        $def['components'][2]['interactions']['drill']['param'] = 'nope';
        $this->assertSame('unknown_param', $this->codes($def)['layout.children[2].interactions.drill.param']);
    }

    public function test_every_registered_component_publishes_a_json_schema(): void
    {
        $registry = $this->app->make(ComponentRegistry::class);
        $this->assertGreaterThan(80, count($registry->all()));
        foreach ($registry->all() as $type => $spec) {
            $schema = $spec->detail()['props_schema'];
            $this->assertSame('object', $schema['type'], $type);
            $this->assertFalse($schema['additionalProperties'], "{$type} props must be closed");
        }
    }
}
