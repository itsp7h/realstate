<?php

namespace Tests\Support\GenUI;

use App\GenUI\Data\DatasetRegistry;

trait UsesGenUIFixtures
{
    protected function useFixtureDatasets(): DatasetRegistry
    {
        $registry = new DatasetRegistry([new FakeMonthlyDataset, new FakeProfileDataset]);
        $this->app->instance(DatasetRegistry::class, $registry);

        return $registry;
    }

    protected function sampleReport(array $overrides = []): array
    {
        return array_replace_recursive([
            'schema_version' => '1.0',
            'title' => 'Business Performance Analysis',
            'presentation' => ['mode' => 'modal', 'profile' => 'financial', 'animation' => 'professional'],
            'data' => [
                'monthly' => ['dataset' => 'test.monthly'],
                'by_building' => [
                    'dataset' => 'test.monthly',
                    'transform' => [
                        'group_by' => ['building'],
                        'aggregate' => [
                            ['column' => 'income', 'fn' => 'sum', 'as' => 'income'],
                            ['column' => 'expenses', 'fn' => 'sum', 'as' => 'expenses'],
                        ],
                        'derive' => [],
                        'sort' => [['column' => 'income', 'dir' => 'desc']],
                    ],
                ],
            ],
            'components' => [
                ['id' => 'summary', 'type' => 'executive_summary', 'props' => ['headline' => 'Alpha carries the portfolio', 'points' => ['Beta ran at a loss in January']]],
                ['id' => 'trend', 'type' => 'line_chart', 'span' => 8, 'data_ref' => 'monthly',
                    'props' => ['x' => 'month', 'series' => [['key' => 'income', 'label' => 'Income'], ['key' => 'expenses']]]],
                ['id' => 'split', 'type' => 'donut_chart', 'span' => 4, 'data_ref' => 'by_building', 'props' => ['category' => 'building', 'value' => 'income']],
                ['id' => 'table', 'type' => 'data_table', 'data_ref' => 'monthly', 'props' => ['sortable' => true, 'totals' => ['income']]],
            ],
            'print' => ['paper' => 'A4', 'orientation' => 'auto'],
        ], $overrides);
    }
}
