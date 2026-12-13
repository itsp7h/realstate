<?php

namespace Tests\Feature\GenUI\Core;

use App\GenUI\Data\DataFrame;
use App\GenUI\Data\Decimal;
use App\GenUI\Data\TransformEngine;
use App\GenUI\Data\TransformException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GenUI\FakeMonthlyDataset;
use Tests\TestCase;

class TransformEngineTest extends TestCase
{
    use RefreshDatabase;

    private function frame(): DataFrame
    {
        $ds = new FakeMonthlyDataset;

        return DataFrame::make($ds->columns(), FakeMonthlyDataset::$rows);
    }

    private function transform(array $t): DataFrame
    {
        return (new TransformEngine)->apply($this->frame(), $t);
    }

    public function test_decimal_rounding_is_exact_and_half_away_from_zero(): void
    {
        $this->assertSame('0.300', Decimal::of(0.1 + 0.2, 3));
        $this->assertSame('2.001', Decimal::of('2.0005', 3));
        $this->assertSame('-2.001', Decimal::of('-2.0005', 3));
        $this->assertSame('0.000', Decimal::of('-0.0001', 3));
        $this->assertNull(Decimal::div(5, 0));
        $this->assertSame('3000.300', Decimal::of(Decimal::sum(['1000.100', '1000.100', '1000.100']), 3));
    }

    public function test_group_and_sum_money_exactly(): void
    {
        $out = $this->transform([
            'group_by' => ['building'],
            'aggregate' => [
                ['column' => 'income', 'fn' => 'sum', 'as' => 'income'],
                ['column' => 'expenses', 'fn' => 'sum', 'as' => 'expenses'],
                ['fn' => 'count', 'as' => 'months'],
            ],
            'sort' => [['column' => 'income', 'dir' => 'desc']],
        ]);

        $this->assertSame([
            ['building' => 'Alpha', 'income' => '2200.300', 'expenses' => '900.050', 'months' => 2],
            ['building' => 'Beta', 'income' => '800.000', 'expenses' => '1000.500', 'months' => 2],
        ], $out->rows);
        $this->assertSame('derived', $out->meta['provenance']);
    }

    public function test_derive_profit_margin_and_division_by_zero(): void
    {
        $out = $this->transform([
            'derive' => [
                ['as' => 'profit', 'op' => 'sub', 'args' => ['income', 'expenses']],
                ['as' => 'margin', 'op' => 'pct', 'args' => ['profit', 'income']],
            ],
            'select' => ['month', 'building', 'profit', 'margin'],
        ]);

        $this->assertSame('600.050', $out->rows[0]['profit']);
        $this->assertSame('60.0', $out->rows[0]['margin']);
        $this->assertSame('-100.000', $out->rows[3]['profit']);
        $this->assertNull($out->rows[3]['margin'], 'margin on zero income is unknown, not 0 or infinity');
        $this->assertSame('percent', $out->column('margin')->type);
    }

    public function test_share_of_total_cumulative_and_rank(): void
    {
        $out = $this->transform([
            'derive' => [
                ['as' => 'share', 'op' => 'share_of_total', 'args' => ['income']],
                ['as' => 'running', 'op' => 'cumulative_sum', 'args' => ['income']],
                ['as' => 'rank', 'op' => 'rank', 'args' => ['income']],
            ],
        ]);

        $this->assertSame(['33.3', '40.0', '26.7', '0.0'], array_column($out->rows, 'share'));
        $this->assertSame('3000.300', $out->rows[3]['running']);
        $this->assertSame([2, 1, 3, 4], array_column($out->rows, 'rank'));
    }

    public function test_filters_sort_limit_and_select(): void
    {
        $out = $this->transform([
            'filter' => [['column' => 'income', 'op' => 'gt', 'value' => 500], ['column' => 'building', 'op' => 'in', 'value' => ['Alpha', 'Beta']]],
            'sort' => [['column' => 'income', 'dir' => 'asc']],
            'limit' => 2,
            'select' => ['building', 'income'],
        ]);

        $this->assertSame([['building' => 'Beta', 'income' => '800.000'], ['building' => 'Alpha', 'income' => '1000.100']], $out->rows);
        $this->assertSame(3, $out->meta['total_before_limit']);
    }

    public function test_numeric_comparison_is_numeric_not_lexical(): void
    {
        $out = $this->transform(['filter' => [['column' => 'income', 'op' => 'gte', 'value' => '1000.1']]]);
        $this->assertCount(2, $out->rows);
    }

    public function test_invalid_column_references_throw(): void
    {
        $this->expectException(TransformException::class);
        $this->transform(['aggregate' => [['column' => 'month', 'fn' => 'sum', 'as' => 'x']]]);
    }
}
