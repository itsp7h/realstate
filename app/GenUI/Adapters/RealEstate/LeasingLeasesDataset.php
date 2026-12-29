<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Data\Decimal;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\LeaseContract;
use App\Models\User;
use Illuminate\Support\Carbon;

class LeasingLeasesDataset extends RealEstateDataset
{
    public const STATUSES = ['active', 'expiring', 'upcoming', 'expired'];

    public function key(): string
    {
        return 'leasing.leases';
    }

    public function title(): string
    {
        return 'Lease contracts';
    }

    public function description(): string
    {
        return 'Lease contracts with tenant, building, unit, start/end dates, monthly and annual rent, security deposit, status and days to expiry. '
            .'Status: active (in force, more than 30 days left), expiring (in force, ends within 30 days), upcoming (not started), expired. '
            .'Filter by status, building_id, tenant_id or expiring_within_days.';
    }

    public function params(): ObjectNode
    {
        return S::obj([
            'status' => S::enum(self::STATUSES)->nullable(),
            'building_id' => self::idParam('Only leases in this building.'),
            'tenant_id' => self::idParam('Only this tenant\'s leases.'),
            'expiring_within_days' => S::int(0, 3650)->nullable()->describe('Only leases ending between today and today + N days.'),
            'limit' => self::limitParam(1000),
        ]);
    }

    public function exampleParams(): array
    {
        return ['status' => 'active', 'building_id' => 1];
    }

    public function columns(): array
    {
        return [
            Column::integer('lease_id', 'Lease ID'),
            Column::string('lease_no', 'Lease no.'),
            Column::integer('tenant_id', 'Tenant ID'),
            Column::string('tenant', 'Tenant'),
            Column::string('building', 'Building'),
            Column::string('unit', 'Unit'),
            Column::date('start_date', 'Start'),
            Column::date('end_date', 'End'),
            Column::money('rent_per_month', 'Rent / month'),
            Column::money('annual_rent', 'Annual rent'),
            Column::money('security_deposit', 'Security deposit'),
            Column::money('ewa_cap', 'EWA cap', 'BHD', 3, 'Monthly EWA amount the landlord absorbs; the tenant pays above it.'),
            Column::string('status', 'Status'),
            Column::integer('days_to_expiry', 'Days to expiry', 'Negative when already ended.', 'days'),
            Column::boolean('renews_automatically', 'Renews automatically', 'True unless the lease has been terminated: it rolls over for another term at its end date.'),
            Column::date('terminated_on', 'Terminated on', 'Last day of a terminated lease; empty when it keeps renewing.'),
        ];
    }

    public function dependsOn(): array
    {
        return ['lease_contracts', 'tenants', 'property_units', 'buildings'];
    }

    public function calculation(): ?string
    {
        return 'Leases renew automatically for another term at their end date unless terminated, so "expiring" means the current term ends within 30 days, not that the tenant is leaving; check renews_automatically. '
            .'Status follows the lease page: expired if the end date has passed (only terminated or replaced leases stay there), upcoming if not started, expiring if the current term ends within 30 days, otherwise active. '
            .'Annual rent = rent per month × 12.';
    }

    protected function fetch(array $params, User $user): DataFrame
    {
        $today = Carbon::today();
        $t = $today->toDateString();
        $t30 = $today->copy()->addDays(30)->toDateString();
        $limit = $this->limit($params, 1000);

        $q = LeaseContract::query()->with(['tenant:id,name', 'propertyUnit:id,building_id,unit_name', 'propertyUnit.building:id,property_name']);

        match ($params['status'] ?? null) {
            'expired' => $q->whereDate('lease_end_date', '<', $t),
            'upcoming' => $q->whereDate('lease_end_date', '>=', $t)->whereDate('lease_start_date', '>', $t),
            'expiring' => $q->whereDate('lease_start_date', '<=', $t)->whereDate('lease_end_date', '>=', $t)->whereDate('lease_end_date', '<=', $t30),
            'active' => $q->whereDate('lease_start_date', '<=', $t)->whereDate('lease_end_date', '>', $t30),
            default => null,
        };

        if (($building = self::building($params['building_id'] ?? null)) !== null) {
            Support::leasesInBuilding($q, $building);
        } elseif (! empty($params['building_id'])) {
            $q->whereRaw('1 = 0');
        }
        if (! empty($params['tenant_id'])) {
            $q->where('tenant_id', $params['tenant_id']);
        }
        if (isset($params['expiring_within_days'])) {
            $q->whereDate('lease_end_date', '>=', $t)
                ->whereDate('lease_end_date', '<=', $today->copy()->addDays((int) $params['expiring_within_days'])->toDateString());
        }

        $q->orderBy('lease_end_date');
        $total = (clone $q)->count();

        $rows = $q->limit($limit)->get()->map(fn (LeaseContract $l) => self::row($l, $today));

        return DataFrame::make($this->columns(), $rows, ['total_matching' => $total, 'truncated' => $total > $limit, 'as_of_date' => $t]);
    }

    public static function row(LeaseContract $l, Carbon $today): array
    {
        return [
            'lease_id' => $l->id,
            'lease_no' => $l->lease_agreement_no,
            'tenant_id' => $l->tenant_id,
            'tenant' => $l->tenant?->name ?? $l->tenant_name,
            'building' => $l->propertyUnit?->building?->property_name ?? $l->property_name,
            'unit' => $l->propertyUnit?->unit_name ?? $l->unit,
            'start_date' => $l->lease_start_date,
            'end_date' => $l->lease_end_date,
            'rent_per_month' => $l->rent_per_month,
            'annual_rent' => $l->rent_per_month !== null ? Decimal::mul($l->rent_per_month, 12) : null,
            'security_deposit' => $l->security_deposit,
            'ewa_cap' => $l->ewa_cap,
            'status' => $l->status,
            'days_to_expiry' => $l->lease_end_date ? (int) $today->diffInDays($l->lease_end_date, false) : null,
            'renews_automatically' => ! $l->isTerminated(),
            'terminated_on' => $l->terminated_on,
        ];
    }
}
