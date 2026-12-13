<?php

namespace App\GenUI\Components\Catalog;

use App\GenUI\Components\ComponentSpec as C;
use App\GenUI\Components\Props as P;
use App\GenUI\Schema\S;

final class StructureComponents
{
    /** @return list<C> */
    public static function specs(): array
    {
        $graphNode = S::obj(['id' => S::str(64), 'label' => S::str(80), 'group' => S::str(40), 'tone' => P::tone(), 'icon' => P::icon()], ['id', 'label']);
        $graphEdge = S::obj(['source' => S::str(64), 'target' => S::str(64), 'label' => S::str(60), 'tone' => P::tone()], ['source', 'target']);

        return [
            new C('timeline', 'structure', 'Timeline',
                'Dated events in order. From data (date/title/description columns) or literal items for narrative milestones.',
                P::obj([
                    'date' => P::column(), 'title' => P::column(), 'description' => P::column(), 'tone_field' => P::column(),
                    'items' => P::textItems(['date' => S::str(40)], 30),
                    'orientation' => S::enum(['vertical', 'horizontal']),
                    'limit' => S::int(1, 100),
                ]),
                binding: 'optional',
                layout: ['default_span' => 6, 'min_span' => 4],
                print: ['behavior' => 'flow']),

            new C('event_history', 'structure', 'Event history',
                'A compact, dense list of dated events (audit-style), newest first.',
                P::obj([
                    'date' => P::column(), 'title' => P::column(), 'description' => P::column(), 'tone_field' => P::column(),
                    'limit' => S::int(1, 200),
                ], ['date', 'title']),
                binding: 'required',
                layout: ['default_span' => 6, 'min_span' => 4],
                print: ['behavior' => 'flow']),

            new C('roadmap', 'structure', 'Roadmap',
                'Phases left to right with their deliverables and status.',
                P::obj([
                    'phases' => S::arr(S::obj([
                        'label' => S::str(80), 'period' => S::str(40), 'status' => S::enum(['done', 'active', 'planned', 'at_risk']),
                        'items' => S::arr(S::str(140), 8),
                    ], ['label']), 8)->min(1),
                ], ['phases']),
                layout: ['default_span' => 12, 'min_span' => 8]),

            new C('process_flow', 'structure', 'Process / flow diagram',
                'Steps connected by arrows. Linear by default; add connectors for branches.',
                P::obj([
                    'steps' => P::textItems([], 12),
                    'direction' => S::enum(['horizontal', 'vertical']),
                    'connectors' => S::arr(S::obj(['from' => S::id(), 'to' => S::id(), 'label' => S::str(40)], ['from', 'to']), 20),
                    'numbered' => S::bool(),
                ], ['steps']),
                layout: ['default_span' => 12, 'min_span' => 6]),

            new C('org_chart', 'structure', 'Organisation structure / hierarchy',
                'A top-down hierarchy. From data (id/parent/label columns) or literal nodes.',
                P::obj([
                    'id_field' => P::column(), 'parent_field' => P::column(), 'label_field' => P::column(), 'sublabel_field' => P::column(),
                    'nodes' => S::arr(S::obj(['id' => S::str(64), 'parent' => S::str(64), 'label' => S::str(80), 'sublabel' => S::str(80), 'tone' => P::tone()], ['id', 'label']), 60),
                    'orientation' => S::enum(['vertical', 'horizontal']),
                ]),
                binding: 'optional',
                layout: ['default_span' => 12, 'min_span' => 6]),

            new C('network_graph', 'structure', 'Network / relationship graph',
                'Nodes and edges: network topology, entity relationships or dependency maps. From data (source/target columns) or literal nodes and edges.',
                P::obj([
                    'variant' => S::enum(['relationship', 'topology', 'dependency']),
                    'source' => P::column(), 'target' => P::column(), 'label' => P::column(), 'value' => P::column(),
                    'nodes' => S::arr($graphNode, 80),
                    'edges' => S::arr($graphEdge, 160),
                    'layout' => S::enum(['force', 'circular', 'layered']),
                    'height' => P::height(),
                ]),
                binding: 'optional',
                layout: ['default_span' => 12, 'min_span' => 6],
                interactions: ['tooltip', 'highlight']),

            new C('comparison_matrix', 'structure', 'Comparison matrix',
                'Rows × columns grid of short values or ticks — feature comparisons, option assessments.',
                P::obj([
                    'row_field' => P::column(), 'column_field' => P::column(), 'value_field' => P::column(),
                    'rows' => S::arr(S::str(80), 20), 'columns' => S::arr(S::str(60), 8),
                    'cells' => S::arr(S::arr(S::obj(['text' => S::str(80), 'tone' => P::tone(), 'check' => S::bool()]), 8), 20),
                    'highlight_column' => S::int(0, 7),
                ]),
                binding: 'optional',
                layout: ['default_span' => 12, 'min_span' => 6]),

            new C('risk_matrix', 'structure', 'Risk matrix',
                'Likelihood × impact grid with risks placed in cells. Scores are assessments and are labelled as such.',
                P::obj([
                    'items' => S::arr(S::obj(['label' => S::str(80), 'likelihood' => S::int(1, 5), 'impact' => S::int(1, 5), 'id' => S::str(8)], ['label', 'likelihood', 'impact']), 30),
                    'label_field' => P::column(), 'likelihood_field' => P::column(), 'impact_field' => P::column(),
                    'size' => S::int(3, 5),
                ]),
                binding: 'optional',
                layout: ['default_span' => 6, 'min_span' => 4]),

            new C('decision_matrix', 'structure', 'Decision matrix',
                'Options scored against weighted criteria, with the weighted total computed and the best option marked.',
                P::obj([
                    'options' => S::arr(S::str(60), 6)->min(2),
                    'criteria' => S::arr(S::obj(['label' => S::str(80), 'weight' => S::num(0, 100)], ['label', 'weight']), 10)->min(1),
                    'scores' => S::arr(S::arr(S::num(0, 10), 6), 10)->describe('scores[criterion][option], 0–10.'),
                ], ['options', 'criteria', 'scores']),
                layout: ['default_span' => 12, 'min_span' => 6]),

            new C('gantt_chart', 'structure', 'Gantt chart',
                'Tasks as bars over time (start/end dates) — leases, projects, maintenance schedules.',
                P::obj([
                    'task' => P::column(), 'start' => P::column(), 'end' => P::column(), 'group' => P::column(), 'tone_field' => P::column(),
                    'today_marker' => S::bool(), 'limit' => S::int(1, 80),
                ], ['task', 'start', 'end']),
                binding: 'required',
                layout: ['default_span' => 12, 'min_span' => 8]),

            new C('kanban_summary', 'structure', 'Kanban-style summary',
                'Columns per status with counts and example items (e.g. maintenance by status).',
                P::obj([
                    'status_field' => P::column(), 'title_field' => P::column(), 'meta_field' => P::column(),
                    'order' => S::arr(S::str(60), 8), 'tones' => S::map(P::tone(), 12), 'per_column' => S::int(1, 10),
                ], ['status_field', 'title_field']),
                binding: 'required',
                layout: ['default_span' => 12, 'min_span' => 8]),

            new C('calendar_view', 'structure', 'Calendar',
                'A month grid with dated entries (expiries, due dates, inspections).',
                P::obj([
                    'date' => P::column(), 'label' => P::column(), 'tone_field' => P::column(),
                    'month' => S::str(7)->pattern('/^\d{4}-\d{2}$/')->describe('YYYY-MM; defaults to the first dated row.'),
                ], ['date', 'label']),
                binding: 'required',
                contexts: ['report'],
                layout: ['default_span' => 6, 'min_span' => 4]),

            new C('occupancy_map', 'structure', 'Occupancy / utilisation map',
                'Every unit (or resource) as a tile grouped by building/floor and coloured by status.',
                P::obj([
                    'group_field' => P::column(), 'label_field' => P::column(), 'status_field' => P::column(),
                    'tones' => S::map(P::tone(), 12), 'legend' => S::bool(),
                ], ['label_field', 'status_field']),
                binding: 'required',
                layout: ['default_span' => 12, 'min_span' => 6]),

            new C('image', 'media', 'Image composition',
                'An image from the application’s asset store (asset ids from the assets dataset), with caption and optional annotations.',
                P::obj([
                    'asset' => S::str(80)->pattern('/^[a-z_\-]+:\d+$/')->describe('Asset id, e.g. "building-image:12".'),
                    'caption' => S::str(200),
                    'fit' => S::enum(['cover', 'contain']),
                    'focus' => S::enum(['center', 'top', 'bottom', 'left', 'right']),
                    'annotations' => S::arr(S::obj(['x' => S::num(0, 1), 'y' => S::num(0, 1), 'label' => S::str(60), 'tone' => P::tone()], ['x', 'y', 'label']), 8),
                    'rounded' => S::bool(),
                ], ['asset']),
                layout: ['default_span' => 6, 'min_span' => 3]),

            new C('image_gallery', 'media', 'Image gallery',
                'Two to eight images in a balanced grid.',
                P::obj([
                    'assets' => S::arr(S::str(80)->pattern('/^[a-z_\-]+:\d+$/'), 8)->min(1),
                    'captions' => S::arr(S::str(120), 8),
                    'columns' => S::int(2, 4),
                ], ['assets']),
                layout: ['default_span' => 12, 'min_span' => 6]),
        ];
    }
}
