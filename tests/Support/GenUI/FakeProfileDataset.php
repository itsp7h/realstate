<?php

namespace Tests\Support\GenUI;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Data\Dataset;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\User;

class FakeProfileDataset extends Dataset
{
    public function key(): string
    {
        return 'test.profile';
    }

    public function title(): string
    {
        return 'Synthetic profile';
    }

    public function description(): string
    {
        return 'Test fixture.';
    }

    public function area(): string
    {
        return 'portfolio';
    }

    public function params(): ObjectNode
    {
        return S::obj(['tenant_id' => S::int(1)], ['tenant_id']);
    }

    public function columns(): array
    {
        return [
            Column::string('name', 'Name'),
            Column::string('status', 'Status'),
            Column::money('balance', 'Balance'),
            Column::date('since', 'Tenant since'),
        ];
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        return DataFrame::make($this->columns(), [['name' => 'Test Tenant '.$params['tenant_id'], 'status' => 'Active', 'balance' => 250.5, 'since' => '2024-03-01']]);
    }
}
