<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\Models\User;
use App\Services\AttentionFeed;

class OperationsAttentionDataset extends RealEstateDataset
{
    public function __construct(private AttentionFeed $feed) {}

    public function key(): string
    {
        return 'operations.attention';
    }

    public function title(): string
    {
        return 'Needs attention';
    }

    public function description(): string
    {
        return 'What needs the signed-in user\'s attention right now — the notification bell: overdue invoices, leases ending within 30 days, '
            .'maintenance awaiting a decision, maintenance not yet assessed. One row per item with a count, tone and link; only items the user\'s role may open (an item whose page the role cannot reach is dropped). '
            .'Empty when nothing needs attention.';
    }

    public function area(): string
    {
        return 'any';
    }

    public function columns(): array
    {
        return [
            Column::string('key', 'Key'),
            Column::string('title', 'Item'),
            Column::string('detail', 'Detail'),
            Column::string('tone', 'Tone', 'danger | warning | info'),
            Column::integer('count', 'Count'),
            Column::string('url', 'Link'),
        ];
    }

    public function dependsOn(): array
    {
        return ['invoices', 'lease_contracts', 'maintenance_requests'];
    }

    public function calculation(): ?string
    {
        return 'Live counts: invoices with status overdue; leases whose end date is within the next 30 days; maintenance requests waiting on supervisor/approval; '
            .'requests still open (not assessed). Filtered by the viewer\'s role; cached for up to one minute.';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        // The feed itself only hides portfolio items from the Maintenance role;
        // an Accountant would still get lease and maintenance items it cannot
        // open. Gate each item on the area its link leads to.
        $items = array_filter($this->feed->items($user), fn (array $i) => match (true) {
            $i['key'] === 'overdue-invoices' => $user->canAccessAccounting(),
            $i['key'] === 'expiring-leases' => $user->canAccessPortfolio(),
            str_starts_with($i['key'], 'maintenance-') => $user->canAccessMaintenance(),
            default => false,
        });

        $rows = array_map(fn (array $i) => [
            'key' => $i['key'],
            'title' => $i['title'],
            'detail' => $i['sub'],
            'tone' => $i['tone'],
            'count' => $i['count'],
            'url' => $i['url'],
        ], array_values($items));

        return DataFrame::make($this->columns(), $rows);
    }
}
