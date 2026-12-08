<?php

namespace Tests\Feature\GenUI\Datasets;

use App\GenUI\Data\DataFrame;
use App\GenUI\Data\Dataset;
use App\GenUI\Data\DatasetRegistry;
use App\GenUI\Schema\Errors;
use App\Models\Building;
use App\Models\BuildingImage;
use App\Models\EwaBill;
use App\Models\EwaPayment;
use App\Models\Expense;
use App\Models\Floor;
use App\Models\Invoice;
use App\Models\InvoiceNote;
use App\Models\LeaseContract;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\PropertyUnit;
use App\Models\Revenue;
use App\Models\Tenant;
use App\Models\User;

/** Record builders for the dataset tests — the app has no factories beyond UserFactory. */
trait BuildsRealEstateData
{
    protected function registry(): DatasetRegistry
    {
        return $this->app->make(DatasetRegistry::class);
    }

    protected function dataset(string $key): Dataset
    {
        $d = $this->registry()->get($key);
        $this->assertNotNull($d, "Dataset {$key} is not registered");

        return $d;
    }

    /** Validate params exactly as the engine would, then resolve. */
    protected function fetchDataset(string $key, array $params = [], ?User $user = null): DataFrame
    {
        $d = $this->dataset($key);
        $errors = new Errors;
        $validated = $d->params()->validate($params, '', $errors);
        $this->assertTrue($errors->isEmpty(), "{$key} params invalid: ".json_encode($errors->all()));

        return $d->resolve($validated ?? [], $user ?? User::factory()->admin()->create());
    }

    protected function makeBuilding(string $name = 'Tower A', string $code = 'TA1'): Building
    {
        return Building::create(['property_name' => $name, 'property_code' => $code]);
    }

    protected function makeFloor(Building $b, string $name = 'Ground'): Floor
    {
        return Floor::create(['building_id' => $b->id, 'floor_name' => $name]);
    }

    protected function makeUnit(Building $b, ?Floor $f, string $name, array $extra = []): PropertyUnit
    {
        return PropertyUnit::create(array_merge([
            'building_id' => $b->id,
            'floor_id' => $f?->id,
            'property_name' => $b->property_name,
            'property_code' => $b->property_code,
            'unit_name' => $name,
        ], $extra));
    }

    protected function makeTenant(string $name = 'Test Tenant'): Tenant
    {
        return Tenant::create(['name' => $name, 'tenant_type' => 'individual']);
    }

    protected function makeLease(?Tenant $t, ?PropertyUnit $u, string $start, string $end, $rent = 500, array $extra = []): LeaseContract
    {
        return LeaseContract::create(array_merge([
            'date' => $start,
            'lease_agreement_no' => 'LA-'.uniqid('', true),
            'tenant_id' => $t?->id,
            'tenant_name' => $t?->name ?? 'Nobody',
            'property_name' => $u?->property_name,
            'property_code' => $u?->property_code,
            'unit_id' => $u?->id,
            'unit' => $u?->unit_name,
            'lease_start_date' => $start,
            'lease_end_date' => $end,
            'rent_per_month' => $rent,
        ], $extra));
    }

    protected function makeInvoice(Tenant $t, string $date, $amount, $vatRate = 0, array $extra = []): Invoice
    {
        $invoice = new Invoice(array_merge([
            'invoice_number' => 'INV-T-'.uniqid('', true),
            'tenant_id' => $t->id,
            'tenant_name' => $t->name,
            'property_name' => 'Tower A',
            'type' => 'rent',
            'lines' => [['property_name' => 'Tower A', 'amount' => $amount]],
            'vat_rate' => $vatRate,
            'invoice_date' => $date,
            'status' => 'issued',
        ], $extra));
        $invoice->recomputeTotals();
        $invoice->save();

        return $invoice;
    }

    protected function pay(Invoice $i, $amount, string $date): Payment
    {
        return Payment::create([
            'payment_number' => 'PAY-T-'.uniqid('', true),
            'invoice_id' => $i->id,
            'amount' => $amount,
            'payment_date' => $date,
            'method' => 'cash',
        ]);
    }

    protected function note(Tenant $t, ?Invoice $i, string $type, $amount, string $date): InvoiceNote
    {
        return InvoiceNote::create([
            'note_number' => strtoupper($type[0]).'N-T-'.uniqid('', true),
            'invoice_id' => $i?->id,
            'tenant_id' => $t->id,
            'type' => $type,
            'amount' => $amount,
            'note_date' => $date,
            'reason' => 'Adjustment',
        ]);
    }

    protected function makeEwaBill(?LeaseContract $l, string $readingDate, string $dueDate, $total, $tenantPortion = null, array $extra = []): EwaBill
    {
        return EwaBill::create(array_merge([
            'bill_number' => 'EWA-T-'.substr(uniqid('', true), -12),
            'lease_contract_id' => $l?->id,
            'tenant_name' => $l?->tenant_name ?? 'Nobody',
            'property_name' => 'Tower A',
            'billing_period' => 'Period',
            'reading_date' => $readingDate,
            'total_amount' => $total,
            'tenant_portion' => $tenantPortion,
            'due_date' => $dueDate,
            'status' => 'issued',
        ], $extra));
    }

    protected function payEwa(EwaBill $b, $amount, string $date): EwaPayment
    {
        return EwaPayment::create([
            'payment_number' => 'EWAPAY-T-'.substr(uniqid('', true), -12),
            'ewa_bill_id' => $b->id,
            'amount' => $amount,
            'payment_date' => $date,
            'method' => 'cash',
        ]);
    }

    protected function makeRequest(string $status, string $date, array $extra = []): MaintenanceRequest
    {
        return MaintenanceRequest::create(array_merge([
            'date' => $date,
            'property' => 'Tower A',
            'tenant' => 'Test Tenant',
            'flat' => '101',
            'contact_no' => '3300000',
            'available_datetime' => $date.' 10:00:00',
            'apartment_status' => 'occupied',
            'status' => $status,
        ], $extra));
    }

    /** A small but complete portfolio touching every table a dataset reads. */
    protected function seedPortfolio(): array
    {
        $b = $this->makeBuilding();
        $f = $this->makeFloor($b);
        $u1 = $this->makeUnit($b, $f, '101', ['unit_type' => 'Flat', 'rent_per_month' => 450]);
        $u2 = $this->makeUnit($b, $f, '102', ['unit_type' => 'Flat']);
        $t = $this->makeTenant('Alpha Trading');
        $l = $this->makeLease($t, $u1, now()->subMonths(3)->toDateString(), now()->addMonths(9)->toDateString(), 500);
        $i = $this->makeInvoice($t, now()->subDays(10)->toDateString(), 500, 10);
        $this->pay($i, 200, now()->subDays(5)->toDateString());
        $this->note($t, null, 'credit', 10, now()->subDays(2)->toDateString());
        $e = $this->makeEwaBill($l, now()->subDays(8)->toDateString(), now()->addDays(10)->toDateString(), 60, 40);
        $this->payEwa($e, 15, now()->subDays(1)->toDateString());
        $this->makeRequest('open', now()->subDays(20)->toDateString(), ['building_id' => $b->id, 'unit_id' => $u1->id]);
        Expense::create(['building_id' => $b->id, 'category' => 'cleaning', 'description' => 'x', 'amount' => 12.5, 'expense_date' => now()->subDays(3)->toDateString()]);
        Revenue::create(['building_id' => $b->id, 'category' => 'parking_fee', 'description' => 'x', 'amount' => 7, 'revenue_date' => now()->subDays(3)->toDateString()]);
        BuildingImage::create(['building_id' => $b->id, 'path' => 'buildings/a.jpg', 'sort_order' => 0]);

        return compact('b', 'f', 'u1', 'u2', 't', 'l', 'i', 'e');
    }
}
