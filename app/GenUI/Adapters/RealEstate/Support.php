<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Decimal;
use App\Models\Building;
use App\Models\EwaBill;
use App\Models\Invoice;
use App\Models\LeaseContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Batch-loading equivalents of per-row model accessors, so a dataset over
 * hundreds of tenants does not fire a query per invoice. Each one mirrors the
 * accessor it replaces exactly (pinned by tests against the accessor).
 */
final class Support
{
    /**
     * Invoices with the aggregates Invoice::getBalanceDueAttribute() needs:
     * payments_sum, credit_sum, debit_sum.
     */
    public static function invoicesWithTotals(): Builder
    {
        return Invoice::query()
            ->withSum('payments as payments_sum', 'amount')
            ->withSum(['invoiceNotes as credit_sum' => fn ($q) => $q->where('type', 'credit')], 'amount')
            ->withSum(['invoiceNotes as debit_sum' => fn ($q) => $q->where('type', 'debit')], 'amount');
    }

    /** total_incl_vat = amount + vat_amount (Invoice::getTotalInclVatAttribute). */
    public static function invoiceTotal(Invoice $i): string
    {
        return Decimal::add($i->amount ?? 0, $i->vat_amount ?? 0);
    }

    /** balance_due = total_incl_vat − paid − credit notes + debit notes (Invoice::getBalanceDueAttribute). */
    public static function invoiceBalance(Invoice $i): string
    {
        $b = Decimal::sub(self::invoiceTotal($i), $i->payments_sum ?? 0);
        $b = Decimal::sub($b, $i->credit_sum ?? 0);

        return Decimal::add($b, $i->debit_sum ?? 0);
    }

    /** EWA bills with payments_sum for EwaBill::getBalanceDueAttribute(). */
    public static function ewaBillsWithTotals(): Builder
    {
        return EwaBill::query()->withSum('payments as payments_sum', 'amount');
    }

    /** EwaBill::effective_tenant_portion: tenant_portion when set, else total_amount. */
    public static function ewaTenantPortion(EwaBill $b): string
    {
        return Decimal::normalise($b->tenant_portion !== null ? $b->tenant_portion : ($b->total_amount ?? 0));
    }

    /** EwaBill::landlord_portion = max(0, total − tenant portion). */
    public static function ewaLandlordPortion(EwaBill $b): string
    {
        $d = Decimal::sub($b->total_amount ?? 0, self::ewaTenantPortion($b));

        return Decimal::cmp($d, 0) < 0 ? '0' : $d;
    }

    /** EwaBill::balance_due = max(0, tenant portion − paid). */
    public static function ewaBalance(EwaBill $b): string
    {
        $d = Decimal::sub(self::ewaTenantPortion($b), $b->payments_sum ?? 0);

        return Decimal::cmp($d, 0) < 0 ? '0' : $d;
    }

    /** Leases in force today — the same test as PropertyUnit::activeContract / Tenant::activeLease. */
    public static function activeLeases(): Builder
    {
        $today = Carbon::today()->toDateString();

        return LeaseContract::query()
            ->whereDate('lease_start_date', '<=', $today)
            ->whereDate('lease_end_date', '>=', $today);
    }

    /**
     * Restrict a lease query to one building. The unit link is tried first;
     * 12 imported contracts have no unit_id but kept property_code / name.
     */
    public static function leasesInBuilding(Builder $q, Building $building): Builder
    {
        return $q->where(function ($w) use ($building) {
            $w->whereHas('propertyUnit', fn ($u) => $u->where('building_id', $building->id))
                ->orWhere(fn ($x) => $x->whereNull('unit_id')->where('property_code', $building->property_code))
                ->orWhere(fn ($x) => $x->whereNull('unit_id')->whereNull('property_code')->where('property_name', $building->property_name));
        });
    }

    /**
     * Resolve a lease to its building id using the same precedence as
     * leasesInBuilding(). Needs propertyUnit loaded.
     *
     * @param  Collection<int, Building>  $buildings
     */
    public static function leaseBuildingId(LeaseContract $lease, Collection $buildings): ?int
    {
        if ($lease->unit_id && $lease->propertyUnit) {
            return $lease->propertyUnit->building_id;
        }
        if ($lease->unit_id) {
            return null;
        }
        if (filled($lease->property_code)) {
            return $buildings->firstWhere('property_code', $lease->property_code)?->id;
        }
        if (filled($lease->property_name)) {
            return $buildings->firstWhere('property_name', $lease->property_name)?->id;
        }

        return null;
    }
}
