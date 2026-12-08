<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\Revenue;
use App\Models\User;

class FinanceRevenueDataset extends RealEstateDataset
{
    public function key(): string
    {
        return 'finance.revenue';
    }

    public function title(): string
    {
        return 'Other revenue';
    }

    public function description(): string
    {
        return 'Manually logged revenue entries (the Revenue module: parking fees, late fees, deposit forfeitures, miscellaneous income) for a date range '
            .'(default: 1 Jan this year to today), newest first, with category, description, building, unit, source and amount. '
            .'Rent and EWA income are NOT here — they are payments (finance.payments / finance.collections).';
    }

    public function area(): string
    {
        return 'accounting';
    }

    public function params(): ObjectNode
    {
        return S::obj([
            'date_from' => self::dateParam('Revenue date from (default: 1 January this year).'),
            'date_to' => self::dateParam('Revenue date to (default: today).'),
            'building_id' => self::idParam('Only this building.'),
            'category' => S::enum(array_keys(Revenue::CATEGORIES))->nullable(),
            'limit' => self::limitParam(2000),
        ]);
    }

    public function columns(): array
    {
        return [
            Column::integer('revenue_id', 'ID'),
            Column::date('revenue_date', 'Date'),
            Column::string('month', 'Month', 'YYYY-MM'),
            Column::string('category', 'Category key'),
            Column::string('category_label', 'Category'),
            Column::string('description', 'Description'),
            Column::integer('building_id', 'Building ID'),
            Column::string('building', 'Building'),
            Column::string('unit', 'Unit'),
            Column::string('source_name', 'Source'),
            Column::money('amount', 'Amount'),
        ];
    }

    public function dependsOn(): array
    {
        return ['revenues', 'buildings', 'property_units'];
    }

    public function calculation(): ?string
    {
        return 'Revenue records as entered, by revenue date. Their sum is the "Other revenue (logged)" line of the P&L.';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        [$from, $to] = $this->period($params);
        $limit = $this->limit($params, 2000);

        $q = Revenue::query()->with(['building:id,property_name', 'unit:id,unit_name'])
            ->whereDate('revenue_date', '>=', $from->toDateString())->whereDate('revenue_date', '<=', $to->toDateString())
            ->when($params['building_id'] ?? null, fn ($q, $v) => $q->where('building_id', $v))
            ->when($params['category'] ?? null, fn ($q, $v) => $q->where('category', $v))
            ->orderByDesc('revenue_date')->orderByDesc('id');
        $total = (clone $q)->count();

        $rows = $q->limit($limit)->get()->map(fn (Revenue $r) => [
            'revenue_id' => $r->id,
            'revenue_date' => $r->revenue_date,
            'month' => $r->revenue_date?->format('Y-m'),
            'category' => $r->category,
            'category_label' => $r->category_label,
            'description' => $r->description,
            'building_id' => $r->building_id,
            'building' => $r->building?->property_name,
            'unit' => $r->unit?->unit_name,
            'source_name' => $r->source_name,
            'amount' => $r->amount,
        ]);

        return DataFrame::make($this->columns(), $rows, [
            'period' => self::periodMeta($from, $to),
            'total_matching' => $total,
            'truncated' => $total > $limit,
            'currency' => 'BHD',
        ]);
    }
}
