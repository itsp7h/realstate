<?php

namespace Tests\Feature\GenUI\Core;

use App\GenUI\Documents\DocumentService;
use App\GenUI\Presentation\DeckValidator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GenUI\UsesGenUIFixtures;
use Tests\TestCase;

class DeckValidatorTest extends TestCase
{
    use RefreshDatabase, UsesGenUIFixtures;

    private DeckValidator $validator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useFixtureDatasets();
        $this->validator = $this->app->make(DeckValidator::class);
    }

    public static function deck(?array $slides = null): array
    {
        return [
            'schema_version' => '1.0',
            'title' => 'Five-Year Business Performance',
            'audience' => 'board_of_directors',
            'aspect_ratio' => '16:9',
            'design' => ['profile' => 'executive_editorial', 'visual_density' => 'balanced'],
            'data' => ['monthly' => ['dataset' => 'test.monthly'],
                'totals' => ['dataset' => 'test.monthly', 'transform' => ['aggregate' => [['column' => 'income', 'fn' => 'sum', 'as' => 'income']]]]],
            'slides' => $slides ?? [
                ['id' => 'opening', 'title' => 'Five Years', 'components' => [
                    ['type' => 'presentation_title', 'position' => ['x' => 0.08, 'y' => 0.2, 'width' => 0.84, 'height' => 0.3], 'props' => ['title' => 'Five Years of Performance']],
                    ['type' => 'big_number', 'frame' => ['x' => 0.08, 'y' => 0.58, 'w' => 0.4, 'h' => 0.3], 'data_ref' => 'totals', 'props' => ['value' => 'income', 'label' => 'Income to date', 'format' => 'money']],
                ]],
                ['id' => 'trend', 'title' => 'Performance over time', 'elements' => [
                    ['id' => 'chart', 'type' => 'line_chart', 'frame' => ['x' => 0.06, 'y' => 0.2, 'w' => 0.6, 'h' => 0.7], 'data_ref' => 'monthly', 'props' => ['x' => 'month', 'y' => 'income']],
                    ['id' => 'msg', 'type' => 'statement', 'frame' => ['x' => 0.7, 'y' => 0.2, 'w' => 0.25, 'h' => 0.5], 'props' => ['text' => 'Income grew every month', 'size' => 'm']],
                ], 'notes' => 'Explain the January dip.'],
            ],
        ];
    }

    public function test_spec_style_deck_validates_with_aliases(): void
    {
        $r = $this->validator->validateDeck(self::deck());

        $this->assertTrue($r->valid(), json_encode($r->errors->all()));
        $this->assertSame('board_of_directors', $r->definition['meta']['audience']);
        $this->assertSame('16:9', $r->definition['settings']['aspect_ratio']);
        $this->assertSame(['x' => 0.08, 'y' => 0.2, 'w' => 0.84, 'h' => 0.3], $r->definition['slides'][0]['elements'][0]['frame']);
        $this->assertSame('presentation_title-1', $r->definition['slides'][0]['elements'][0]['id']);
    }

    public function test_overlap_bounds_and_overflow_are_detected(): void
    {
        $deck = self::deck([['id' => 's1', 'elements' => [
            ['id' => 'a', 'type' => 'statement', 'frame' => ['x' => 0.1, 'y' => 0.1, 'w' => 0.5, 'h' => 0.12], 'props' => ['text' => str_repeat('Revenue grew strongly across the portfolio. ', 6), 'size' => 'xl']],
            ['id' => 'b', 'type' => 'line_chart', 'frame' => ['x' => 0.3, 'y' => 0.15, 'w' => 0.6, 'h' => 0.6], 'data_ref' => 'monthly', 'props' => ['x' => 'month', 'y' => 'income']],
            ['id' => 'c', 'type' => 'kpi_card', 'frame' => ['x' => 0.7, 'y' => 0.8, 'w' => 0.4, 'h' => 0.15], 'data_ref' => 'totals', 'props' => ['value' => 'income', 'label' => 'Income']],
            ['id' => 'bg', 'type' => 'shape', 'frame' => ['x' => -0.02, 'y' => 0, 'w' => 1.04, 'h' => 0.5], 'props' => ['shape' => 'rect', 'fill' => 'accent_soft']],
        ]]]);
        $codes = array_column($this->validator->validateDeck($deck)->errors->all(), 'code', 'path');

        $this->assertSame('text_overflow', $codes['slides[0].elements[0].props.text']);
        $this->assertSame('overlap', $codes['slides[0].elements[1].frame']);
        $this->assertSame('out_of_bounds', $codes['slides[0].elements[2].frame']);
        $this->assertArrayNotHasKey('slides[0].elements[3].frame', $codes, 'decorative shapes may bleed and sit underneath');
    }

    public function test_report_only_components_and_connectors_to_missing_elements(): void
    {
        $deck = self::deck([['id' => 's1', 'elements' => [
            ['id' => 'cal', 'type' => 'calendar_view', 'frame' => ['x' => 0.1, 'y' => 0.1, 'w' => 0.4, 'h' => 0.4], 'data_ref' => 'monthly', 'props' => ['date' => 'month', 'label' => 'building']],
            ['id' => 'link', 'type' => 'connector', 'frame' => ['x' => 0.5, 'y' => 0.5, 'w' => 0.1, 'h' => 0.1], 'props' => ['from' => 'cal', 'to' => 'ghost']],
        ]]]);
        $codes = array_column($this->validator->validateDeck($deck)->errors->all(), 'code', 'path');

        $this->assertSame('wrong_context', $codes['slides[0].elements[0].type']);
        $this->assertSame('unknown_element', $codes['slides[0].elements[1].props.to']);
    }

    public function test_connectors_need_no_frame_of_their_own(): void
    {
        $deck = self::deck([['id' => 's1', 'elements' => [
            ['id' => 'a', 'type' => 'shape', 'frame' => ['x' => 0.1, 'y' => 0.4, 'w' => 0.2, 'h' => 0.2], 'props' => ['shape' => 'rounded', 'label' => 'Logged']],
            ['id' => 'b', 'type' => 'shape', 'frame' => ['x' => 0.6, 'y' => 0.4, 'w' => 0.2, 'h' => 0.2], 'props' => ['shape' => 'triangle', 'label' => 'Closed']],
            ['id' => 'k', 'type' => 'connector', 'props' => ['from' => 'a', 'to' => 'b', 'route' => 'elbow']],
        ]]]);
        $r = $this->validator->validateDeck($deck);

        $this->assertTrue($r->valid(), json_encode($r->errors->all()));
    }

    public function test_deck_documents_support_slide_patch_operations(): void
    {
        $user = User::factory()->admin()->create();
        $docs = $this->app->make(DocumentService::class);
        [$doc] = $docs->create($user, self::deck());
        $this->assertSame('deck', $doc->kind);

        [, $touched] = $docs->patch($doc, $user, [
            ['op' => 'duplicate_slide', 'id' => 'trend'],
            ['op' => 'update_element', 'slide' => 'trend', 'id' => 'msg', 'changes' => ['props' => ['text' => 'Income rose in February']]],
            ['op' => 'set_narration', 'slide' => 'trend', 'language' => 'ar', 'script' => 'ارتفع الدخل في فبراير'],
            ['op' => 'reorder_slides', 'order' => ['trend', 'opening', 'trend-copy']],
        ], 1);

        $def = $docs->definition($doc->fresh());
        $this->assertSame(['trend', 'opening', 'trend-copy'], array_column($def['slides'], 'id'));
        $this->assertSame('Income rose in February', $def['slides'][0]['elements'][1]['props']['text']);
        $this->assertSame('Income grew every month', $def['slides'][2]['elements'][1]['props']['text'], 'the copy was taken before the edit');
        $this->assertArrayNotHasKey('narration', $def['slides'][2]);
        $this->assertContains('trend', $touched);
    }
}
