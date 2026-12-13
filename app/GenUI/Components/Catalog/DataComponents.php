<?php

namespace App\GenUI\Components\Catalog;

use App\GenUI\Components\ComponentSpec as C;
use App\GenUI\Components\Props as P;
use App\GenUI\Schema\S;

final class DataComponents
{
    /** @return list<C> */
    public static function specs(): array
    {
        $col = S::obj([
            'key' => P::column(),
            'label' => S::str(60),
            'format' => P::format(),
            'align' => S::enum(['start', 'center', 'end']),
            'width' => S::enum(['xs', 's', 'm', 'l', 'auto']),
            'tone_rule' => P::toneRule()->describe('Colour negative/positive numbers.'),
            'bar' => S::bool()->describe('Draw an in-cell bar proportional to the column maximum.'),
            'tones' => S::map(P::tone(), 20)->describe('Status value → tone, rendered as a pill.'),
        ], ['key']);

        $conditional = S::arr(S::obj([
            'column' => P::column(),
            'op' => S::enum(['gt', 'gte', 'lt', 'lte', 'eq', 'neq']),
            'value' => S::scalar(120),
            'tone' => P::tone(),
        ], ['column', 'op', 'value', 'tone']), 6);

        $table = [
            'columns' => S::arr($col, 16),
            'page_size' => S::int(5, 100),
            'searchable' => S::bool()->describe('Server-side search box.'),
            'sortable' => S::bool()->describe('Server-side column sorting.'),
            'default_sort' => S::obj(['column' => P::column(), 'dir' => S::enum(['asc', 'desc'])], ['column']),
            'totals' => S::arr(P::column(), 10)->describe('Numeric columns to total (computed server-side).'),
            'highlight_rows' => $conditional,
            'density' => S::enum(['compact', 'comfortable']),
            'row_link' => S::obj(['entity' => S::enum(['tenant', 'building', 'unit', 'lease', 'invoice']), 'key' => P::column()], ['entity', 'key'])
                ->describe('Clicking a row opens that record in the application (permission-checked).'),
        ];

        $tableLayout = ['default_span' => 12, 'min_span' => 6];
        $tablePrint = ['behavior' => 'paginate', 'repeat_header' => true];

        return [
            new C('data_table', 'data', 'Interactive table',
                'Rows of the bound dataset with server-side sorting, search and paging, optional totals, in-cell bars and status pills.',
                P::obj($table), binding: 'required',
                layout: $tableLayout, print: $tablePrint,
                interactions: ['sort', 'search', 'paginate', 'row_link', 'expand'],
                a11y: 'Real <table> with scoped headers; sort state announced.'),

            new C('grouped_table', 'data', 'Grouped table',
                'A table grouped by one column with subtotals per group.',
                P::obj($table + ['group_by' => P::column(), 'collapsed' => S::bool()], ['group_by']), binding: 'required',
                layout: $tableLayout, print: $tablePrint, interactions: ['sort', 'expand']),

            new C('ranked_list', 'data', 'Ranked list',
                'Top-N list with rank, label, value and a proportional bar.',
                P::obj([
                    'label_field' => P::column(), 'value_field' => P::column(), 'sublabel_field' => P::column(),
                    'format' => P::format(), 'limit' => S::int(1, 50), 'order' => S::enum(['desc', 'asc']), 'show_bar' => S::bool(),
                    'tone' => P::tone(),
                ], ['label_field', 'value_field']), binding: 'required',
                columnTypes: ['integer', 'decimal', 'money', 'percent'],
                layout: ['default_span' => 4, 'min_span' => 3]),

            new C('financial_statement', 'data', 'Financial statement',
                'Statement layout (P&L, cash flow): indented lines, subtotals and totals, one or more amount columns.',
                P::obj([
                    'line_field' => P::column(), 'kind_field' => P::column('Column with header|line|subtotal|total'),
                    'level_field' => P::column(), 'amounts' => S::arr(S::obj(['key' => P::column(), 'label' => S::str(40)], ['key']), 6)->min(1),
                    'format' => P::format(), 'negative_style' => S::enum(['minus', 'parentheses']),
                ], ['line_field', 'amounts']), binding: 'required',
                layout: ['default_span' => 8, 'min_span' => 6], print: $tablePrint),

            new C('aging_analysis', 'data', 'Aging analysis',
                'Outstanding amounts by age bucket: a proportional bucket strip plus the bucket table.',
                P::obj([
                    'bucket_field' => P::column(), 'value_field' => P::column(), 'count_field' => P::column(),
                    'format' => P::format(), 'title' => S::str(80),
                ], ['bucket_field', 'value_field']), binding: 'required',
                layout: ['default_span' => 6, 'min_span' => 4]),

            new C('transaction_history', 'data', 'Transaction history',
                'Ledger view: date, reference, description, debit, credit and running balance.',
                P::obj([
                    'date' => P::column(), 'reference' => P::column(), 'description' => P::column(),
                    'debit' => P::column(), 'credit' => P::column(), 'balance' => P::column(),
                    'page_size' => S::int(5, 100), 'format' => P::format(),
                ], ['date']), binding: 'required',
                layout: $tableLayout, print: $tablePrint, interactions: ['paginate']),

            new C('comparison_table', 'data', 'Comparison table',
                'Entities as rows, measures as columns, with the best/worst value per column marked.',
                P::obj([
                    'label_field' => P::column(),
                    'measures' => S::arr(S::obj(['key' => P::column(), 'label' => S::str(40), 'format' => P::format(), 'better' => S::enum(['higher', 'lower', 'none'])], ['key']), 8)->min(1),
                ], ['label_field', 'measures']), binding: 'required',
                layout: $tableLayout, print: $tablePrint),

            new C('data_quality', 'data', 'Data quality indicator',
                'Freshness, completeness (missing values per column) and provenance of a binding — so readers can judge the figures.',
                P::obj(['binding' => S::id(), 'columns' => S::arr(P::column(), 12)], ['binding']),
                layout: ['default_span' => 4, 'min_span' => 3]),
        ];
    }
}
