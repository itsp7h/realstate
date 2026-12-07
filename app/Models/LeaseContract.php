<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class LeaseContract extends Model
{
    use Auditable;
    protected $fillable = [
        'date',
        'lease_agreement_no',
        'tenant_id',
        'tenant_name',
        'property_name',
        'property_code',
        'block_name',
        'block_code',
        'floor_name',
        'floor_code',
        'unit_id',
        'unit',
        'description',
        'lease_start_date',
        'lease_end_date',
        'lease_break_date',
        'notice_period',
        'rental_income_ledger',
        'currency',
        'security_deposit',
        'ewa_cap',
        'invoicing_frequency',
        'rent_start_date',
        'rent_end_date',
        'rent_per_month',
        'service_frequency',
        'service_start_date',
        'service_end_date',
        'service_amount_bd_excl_vat',
        'vat_enabled',
        'vat_rate',
        'remarks',
    ];

    protected $casts = [
        'date'               => 'date',
        'lease_start_date'   => 'date',
        'lease_end_date'     => 'date',
        'lease_break_date'   => 'date',
        'rent_start_date'    => 'date',
        'rent_end_date'      => 'date',
        'service_start_date' => 'date',
        'service_end_date'   => 'date',
        'ewa_cap'            => 'decimal:3',
        'vat_enabled'        => 'boolean',
        'vat_rate'           => 'decimal:2',
    ];

    public function getEffectiveVatRateAttribute(): float
    {
        return $this->vat_enabled ? (float) $this->vat_rate : 0.0;
    }

    protected function status(): Attribute
    {
        return Attribute::make(get: function () {
            $today = Carbon::today();
            if ($this->lease_end_date < $today) return 'expired';
            if ($this->lease_start_date > $today) return 'upcoming';
            if ($this->lease_end_date <= $today->copy()->addDays(30)) return 'expiring';
            return 'active';
        });
    }

    /**
     * Where this lease is, in the words somebody would use at the counter:
     * the flat first, then the building it sits in.
     *
     * Both are plain columns on the row rather than a hop through
     * `propertyUnit` — `unit_id` is null on 12 of the imported contracts
     * while `unit` and `property_name` survived the import, so reading the
     * relation would blank out exactly the rows that need naming most.
     */
    protected function place(): Attribute
    {
        return Attribute::make(get: fn () => collect([$this->unit, $this->property_name])
            ->filter(fn ($part) => filled($part))
            ->implode(', '));
    }

    /**
     * The EWA account the flat's electricity is billed under.
     *
     * It belongs to the unit, not to the lease -- the account outlives any
     * one tenancy -- so this reads through rather than storing a second copy
     * that could drift from the unit's own record.
     *
     * The relation is tried first, then a lookup by the unit name the lease
     * carries: `unit_id` is null on 12 of the imported contracts while `unit`
     * and `property_code` survived, and those are the rows most likely to be
     * consulted for a bill.
     */
    protected function ewaAccountNo(): Attribute
    {
        return Attribute::make(get: function () {
            // When the lease points at a real unit row, that row is the
            // answer -- including when it has no account recorded. Falling
            // through to the name lookup here would find a *different* unit
            // that happens to share the name (several buildings have a flat
            // "13") and print a stranger's account against this lease.
            if ($this->propertyUnit !== null) {
                return $this->propertyUnit->electricity_ac_no;
            }

            // Without a building to narrow by, a flat name alone is not
            // enough: "13" exists in most of them. An account printed against
            // the wrong flat is worse than no account at all, so say nothing.
            if (blank($this->unit) || (blank($this->property_code) && blank($this->property_name))) {
                return null;
            }

            $matches = PropertyUnit::query()
                ->where('unit_name', $this->unit)
                ->when(
                    filled($this->property_code),
                    fn ($q) => $q->where('property_code', $this->property_code),
                    fn ($q) => $q->where('property_name', $this->property_name),
                )
                ->limit(2)
                ->pluck('electricity_ac_no');

            return $matches->count() === 1 ? $matches->first() : null;
        })->shouldCache();
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function propertyUnit(): BelongsTo
    {
        return $this->belongsTo(PropertyUnit::class, 'unit_id');
    }

    public static function generateNumber(): string
    {
        $prefix = 'LA-' . now()->year . '-';
        $last   = static::where('lease_agreement_no', 'like', $prefix . '%')
                        ->orderByDesc('lease_agreement_no')->value('lease_agreement_no');
        $seq    = $last ? (int) substr($last, -3) + 1 : 1;
        return $prefix . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
    }
}
