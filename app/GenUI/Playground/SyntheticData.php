<?php

namespace App\GenUI\Playground;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Data\DatasetRegistry;
use App\GenUI\Data\TransformEngine;
use App\GenUI\Schema\Errors;
use App\Models\User;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Playground data (§30): frames with each real dataset's exact columns but
 * invented, clearly labelled rows, so a definition previews and validates
 * against the real schema without reading a single company record. Values
 * are deterministic (same dataset → same numbers) so previews are stable.
 * Role access still applies: a dataset the user may not read is not faked.
 */
class SyntheticData
{
    public const SOURCE = 'Synthetic demonstration data, not company records';

    private const BUILDINGS = ['Sample Plaza A', 'Sample Plaza B', 'Sample Tower C', 'Sample Court D', 'Sample House E', 'Sample Yard F'];

    private const STATUSES = ['active', 'pending', 'overdue', 'completed', 'open', 'closed'];

    private const CATEGORIES = ['Rent', 'Service charge', 'Utilities', 'Maintenance', 'Parking', 'Other'];

    public function __construct(private DatasetRegistry $datasets, private TransformEngine $transforms) {}

    /** @return array<string, array> binding id → frame array, as the real resolver returns */
    public function resolve(array $bindings, User $user): array
    {
        $out = [];
        foreach ($bindings as $id => $binding) {
            $out[$id] = $this->one((string) $id, (array) $binding, $user)->toArray();
        }

        return $out;
    }

    private function one(string $id, array $binding, User $user): DataFrame
    {
        try {
            if (isset($binding['inline'])) {
                // The definition's own rows: nothing to invent.
                $cols = array_map(fn (array $c) => Column::fromArray($c + ['type' => 'string']), $binding['inline']['columns'] ?? []);
                $frame = DataFrame::make($cols, $binding['inline']['rows'] ?? [], ['provenance' => 'ai_supplied', 'source' => 'Supplied in the definition']);
            } else {
                $dataset = $this->datasets->get((string) ($binding['dataset'] ?? ''));
                if ($dataset === null) {
                    return $this->error($id, 'unknown_dataset', 'The dataset "'.($binding['dataset'] ?? '').'" does not exist.');
                }
                if (! $dataset->authorize($user)) {
                    return $this->error($id, 'forbidden', 'Your role cannot read this data, so it is not previewed either.');
                }
                $errors = new Errors;
                $params = $dataset->params()->validate($binding['params'] ?? [], 'params', $errors);
                $columns = $dataset->columns();
                // All-numeric datasets are one-row summaries (e.g. portfolio.overview); monthly ones get a year.
                $count = ! array_filter($columns, fn (Column $c) => ! $c->isNumeric()) ? 1
                    : (array_filter($columns, fn (Column $c) => in_array($c->type, ['date', 'datetime'], true) || str_contains($c->key, 'month')) ? 12 : 6);
                $frame = DataFrame::make($columns, $this->rows($dataset->key(), $columns, $count, is_array($params) ? $params : []), [
                    'dataset' => $dataset->key(), 'title' => $dataset->title(), 'provenance' => 'synthetic', 'synthetic' => true,
                    'source' => self::SOURCE, 'as_of' => now()->toAtomString(), 'params' => $params,
                ]);
            }
            if (! empty($binding['transform'])) {
                $frame = $this->transforms->apply($frame, $binding['transform']);
            }
        } catch (Throwable $e) {
            return $this->error($id, 'transform', 'This data could not be prepared: '.mb_substr($e->getMessage(), 0, 160));
        }
        $frame->meta['binding'] = $id;
        $frame->meta['synthetic'] = $frame->meta['synthetic'] ?? false;
        if (isset($binding['title'])) {
            $frame->meta['title'] = $binding['title'];
        }

        return $frame;
    }

    /** @param  list<Column>  $columns */
    private function rows(string $key, array $columns, int $count, array $params): array
    {
        $year = (int) ($params['year'] ?? now()->year);
        $start = CarbonImmutable::create(max(2000, min(2100, $year)), 1, 1);
        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            $row = [];
            foreach ($columns as $c) {
                $row[$c->key] = $this->value($key, $c, $i, $start);
            }
            $rows[] = $this->reconcile($row, $columns, crc32("{$key}|{$i}") % 1000 / 1000);
        }

        return $rows;
    }

    /**
     * Keep the figures in one row consistent with each other (occupied never
     * exceeds units, profit is income less expenses…), so a preview never
     * shows numbers that look like a bug.
     *
     * @param  list<Column>  $columns
     */
    private function reconcile(array $row, array $columns, float $r): array
    {
        $scale = [];
        foreach ($columns as $c) {
            $scale[$c->key] = $c->scale();
        }
        $has = fn (string ...$keys) => ! array_diff($keys, array_keys($row));
        if ($has('units', 'occupied_units')) {
            $row['units'] = max(4, (int) $row['units']);
            $row['occupied_units'] = (int) round($row['units'] * (0.55 + 0.4 * $r));
            if ($has('vacant_units')) {
                $row['vacant_units'] = $row['units'] - $row['occupied_units'];
            }
            if ($has('occupancy_pct')) {
                $row['occupancy_pct'] = round($row['occupied_units'] / $row['units'] * 100, $scale['occupancy_pct'] ?? 1);
            }
        }
        foreach ([['profit', 'income', 'expenses'], ['net_profit', 'total_revenue', 'total_expenses'], ['net', 'income', 'expenses']] as [$out, $plus, $minus]) {
            if ($has($out, $plus, $minus)) {
                $row[$out] = round($row[$plus] - $row[$minus], $scale[$out] ?? 3);
            }
        }
        foreach ([['contracted_annual_rent', 'contracted_monthly_rent'], ['annual_rent', 'rent_per_month']] as [$year, $month]) {
            if ($has($year, $month)) {
                $row[$year] = round($row[$month] * 12, $scale[$year] ?? 3);
            }
        }

        return $row;
    }

    private function value(string $dataset, Column $c, int $i, CarbonImmutable $start): mixed
    {
        // Deterministic 0..1 per dataset/column/row, with a gentle trend so series look plausible.
        $r = (crc32("{$dataset}|{$c->key}|{$i}") % 1000) / 1000;
        $k = strtolower($c->key);

        return match ($c->type) {
            'date' => $start->addMonths($i)->toDateString(),
            'datetime' => $start->addMonths($i)->setTime(9, 0)->toAtomString(),
            'boolean' => $i % 3 !== 2,
            'percent' => round(55 + 40 * $r, $c->scale()),
            'integer' => match (true) {
                str_contains($k, 'year') => (int) $start->year - $i,
                str_contains($k, 'month') => $i % 12 + 1,
                $k === 'sort_order' || str_ends_with($k, '_id') => $i + 1,
                default => 1 + (int) round(48 * $r),
            },
            'money' => round((str_contains($k, 'expense') || str_contains($k, 'cost') ? 4000 : 12000) * (1 + $r + 0.04 * $i), $c->scale()),
            'decimal', 'number' => round(10 + 90 * $r, $c->scale()),
            default => $this->text($k, $c->label, $i),
        };
    }

    private function text(string $key, string $label, int $i): string
    {
        return match (true) {
            str_contains($key, 'building') || str_contains($key, 'property') => self::BUILDINGS[$i % count(self::BUILDINGS)],
            str_contains($key, 'tenant') || str_contains($key, 'customer') => 'Sample tenant '.($i + 1),
            str_contains($key, 'unit') => chr(65 + $i % 5).'-'.(101 + $i),
            str_contains($key, 'status') || str_contains($key, 'state') => self::STATUSES[$i % count(self::STATUSES)],
            str_contains($key, 'month') && str_contains($key, 'label') => CarbonImmutable::create(2026, 1 + $i % 12, 1)->format('M Y'),
            str_contains($key, 'month') || str_contains($key, 'period') => CarbonImmutable::create(2026, 1 + $i % 12, 1)->format('Y-m'),
            str_contains($key, 'category') || str_contains($key, 'type') || str_contains($key, 'kind') => self::CATEGORIES[$i % count(self::CATEGORIES)],
            default => trim($label ?: 'Item').' '.($i + 1),
        };
    }

    private function error(string $id, string $code, string $message): DataFrame
    {
        return new DataFrame([], [], ['binding' => $id, 'error' => $message, 'error_code' => $code]);
    }
}
