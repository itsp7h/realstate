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
        'original_lease_end_date' => 'date',
        'renewal_count'      => 'integer',
        'terminated_on'      => 'date',
        'ewa_cap'            => 'decimal:3',
        'vat_enabled'        => 'boolean',
        'vat_rate'           => 'decimal:2',
    ];

    public function getEffectiveVatRateAttribute(): float
    {
        return $this->vat_enabled ? (float) $this->vat_rate : 0.0;
    }

    /**
     * Length of one renewal term, in months: the length the contract was
     * signed for, taken from its original end date so a renewal never
     * stretches the next one.
     */
    public function termMonths(): int
    {
        $start = $this->lease_start_date;
        $end   = $this->original_lease_end_date ?? $this->lease_end_date;

        if (! $start || ! $end || $end->lt($start)) {
            return 12;
        }

        return max(1, (int) round(abs($start->diffInDays($end->copy()->addDay())) / 30.4375));
    }

    public function isTerminated(): bool
    {
        return $this->terminated_on !== null;
    }

    /**
     * A later contract on the same unit. When one exists, this contract was
     * replaced and must not roll over on top of it.
     *
     * Matched by unit_id, or by unit name within the same building: unit_id
     * is blank on some imported rows while the names survived.
     */
    public function successor(): ?self
    {
        $byId   = filled($this->unit_id);
        $byName = filled($this->unit) && (filled($this->property_code) || filled($this->property_name));

        if (! $byId && ! $byName || ! $this->lease_start_date) {
            return null;
        }

        return static::query()
            ->whereKeyNot($this->getKey())
            ->whereDate('lease_start_date', '>', $this->lease_start_date->toDateString())
            ->where(function ($q) use ($byId, $byName) {
                if ($byId) {
                    $q->orWhere('unit_id', $this->unit_id);
                }
                if ($byName) {
                    $q->orWhere(function ($q) {
                        $q->where('unit', $this->unit)->where(function ($q) {
                            if (filled($this->property_code)) {
                                $q->orWhere('property_code', $this->property_code);
                            }
                            if (filled($this->property_name)) {
                                $q->orWhere('property_name', $this->property_name);
                            }
                        });
                    });
                }
            })
            ->orderBy('lease_start_date')
            ->first();
    }

    /**
     * What a renewal would do today: the new end date and how many terms it
     * takes to get there, or null when the contract is not due one (still
     * running, terminated, or replaced by a later contract on the unit).
     *
     * @return array{end: Carbon, terms: int}|null
     */
    public function plannedRenewal(?Carbon $today = null): ?array
    {
        $today ??= Carbon::today();

        if ($this->isTerminated() || ! $this->lease_end_date || ! $this->lease_start_date
            || $this->lease_end_date->gte($today) || $this->isReplaced()) {
            return null;
        }

        return $this->rollForward($today);
    }

    /**
     * The term arithmetic on its own, for callers that already know the
     * contract rolls over.
     *
     * @return array{end: Carbon, terms: int}
     */
    private function rollForward(Carbon $today): array
    {
        $months = $this->termMonths();
        $end    = $this->lease_end_date->copy();
        $terms  = 0;

        while ($end->lt($today)) {
            $end = $end->copy()->addDay()->addMonthsNoOverflow($months)->subDay();
            $terms++;
        }

        return ['end' => $end, 'terms' => $terms];
    }

    /**
     * Roll the contract over, one term at a time, until it covers $today.
     *
     * Leases here renew by themselves until someone terminates them. Rent and
     * service end dates that ran with the lease move with it, so invoicing
     * keeps going. Returns the number of terms added (0 when nothing was due).
     */
    public function renewIfDue(?Carbon $today = null): int
    {
        $plan = $this->plannedRenewal($today);

        if ($plan === null) {
            return 0;
        }

        $oldEnd  = $this->lease_end_date->copy();
        $changes = [
            'original_lease_end_date' => $this->original_lease_end_date ?? $oldEnd,
            'lease_end_date'          => $plan['end'],
            'renewal_count'           => (int) $this->renewal_count + $plan['terms'],
        ];

        foreach (['rent_end_date', 'service_end_date'] as $col) {
            if ($this->{$col} && $this->{$col}->isSameDay($oldEnd)) {
                $changes[$col] = $plan['end'];
            }
        }

        $this->forceFill($changes)->save();

        return $plan['terms'];
    }

    /**
     * Whether a later contract on the same unit has taken over from this one.
     * Lists load the answer with withReplaced() instead of asking per row.
     */
    public function isReplaced(): bool
    {
        return array_key_exists('is_replaced', $this->attributes)
            ? (bool) $this->attributes['is_replaced']
            : $this->successor() !== null;
    }

    /** True when the contract rolls over at the end of its term. */
    public function renews(): bool
    {
        return ! $this->isTerminated() && ! $this->isReplaced();
    }

    /**
     * The end of the term the contract is in today.
     *
     * `lease_end_date` is only as fresh as the last leases:auto-renew run.
     * This applies the renewal rule at read time, so screens and reports are
     * right whether or not that run has happened. Show this one; edit the
     * stored column.
     */
    protected function currentEndDate(): Attribute
    {
        return Attribute::make(get: fn () => $this->plannedRenewal()['end'] ?? $this->lease_end_date);
    }

    protected function currentRentEndDate(): Attribute
    {
        return Attribute::make(get: fn () => $this->rolledWithLease($this->rent_end_date));
    }

    protected function currentServiceEndDate(): Attribute
    {
        return Attribute::make(get: fn () => $this->rolledWithLease($this->service_end_date));
    }

    /** Terms renewed so far, counting any the nightly run has yet to save. */
    protected function currentRenewalCount(): Attribute
    {
        return Attribute::make(get: fn () => (int) $this->renewal_count + ($this->plannedRenewal()['terms'] ?? 0));
    }

    /** A rent or service end date moves with the lease only if it ran with it. */
    private function rolledWithLease(?Carbon $date): ?Carbon
    {
        return $date && $this->lease_end_date && $date->isSameDay($this->lease_end_date)
            ? $this->current_end_date
            : $date;
    }

    /**
     * End the contracts this one takes over from: earlier ones on the same
     * unit still running on its start date end the day before it. Called
     * wherever a contract is created, by hand or by import, so that two
     * contracts are never invoiced for one unit.
     *
     * @return \Illuminate\Support\Collection<int, self>
     */
    public function endReplaced(): \Illuminate\Support\Collection
    {
        if (! $this->lease_start_date) {
            return collect();
        }

        $start = $this->lease_start_date->toDateString();

        return static::query()
            ->whereKeyNot($this->getKey())
            ->whereNull('terminated_on')
            ->whereDate('lease_start_date', '<', $start)
            ->whereDate('lease_end_date', '>=', $start)
            ->get()
            ->filter(fn (self $old) => $old->successor()?->is($this) ?? false)
            ->each(fn (self $old) => $old->terminate(
                $this->lease_start_date->copy()->subDay(),
                'Replaced by '.($this->lease_agreement_no ?: 'contract #'.$this->id)
            ))
            ->values();
    }

    /**
     * End the contract on $date: it stops rolling over, and it (and its rent
     * and service periods) end that day.
     */
    public function terminate(Carbon $date, ?string $reason = null): void
    {
        $changes = [
            'terminated_on'      => $date,
            'termination_reason' => $reason,
            'lease_end_date'     => $date,
        ];

        foreach (['rent_end_date', 'service_end_date'] as $col) {
            if ($this->{$col} && ($this->{$col}->gt($date) || $this->{$col}->isSameDay($this->lease_end_date))) {
                $changes[$col] = $date;
            }
        }

        $this->forceFill($changes)->save();
    }

    /**
     * Undo a termination entered by mistake: the contract renews again, and
     * the end dates the termination overwrote come back.
     *
     * A date is restored only while it still holds what the termination set;
     * one corrected by hand since then is left alone. Returns false when the
     * old end date is no longer on record (the audit log can be cleared), so
     * the caller can ask for the dates to be checked.
     */
    public function reinstate(): bool
    {
        $before  = $this->datesBeforeTermination();
        $changes = ['terminated_on' => null, 'termination_reason' => null];

        foreach ($before ?? [] as $col => $date) {
            if ($this->{$col}?->isSameDay($this->terminated_on)) {
                $changes[$col] = $date;
            }
        }

        $this->forceFill($changes)->save();

        return $before !== null;
    }

    /**
     * The end dates the current termination replaced, from the audit entry it
     * left. Only the entry that took the contract from running to terminated
     * counts, so a termination whose date was changed later still leads back
     * to the real dates.
     *
     * @return array<string, Carbon>|null  null when there is no such entry
     */
    private function datesBeforeTermination(): ?array
    {
        $entry = AuditLog::query()
            ->where('entity_type', class_basename($this))
            ->where('entity_id', $this->getKey())
            ->where('action', 'updated')
            ->latest('id')
            ->get()
            // getAttribute(), not ->changes: from inside a model that reads
            // Eloquent's own protected $changes property, not the column.
            ->map(fn (AuditLog $log) => $log->getAttribute('changes'))
            ->first(fn (?array $changes) => isset($changes['terminated_on']['to'])
                && ($changes['terminated_on']['from'] ?? null) === null);

        if ($entry === null) {
            return null;
        }

        $dates = [];
        foreach (['lease_end_date', 'rent_end_date', 'service_end_date'] as $col) {
            if ($from = $entry[$col]['from'] ?? null) {
                // Logged as a UTC instant; the day is only right in app time.
                $dates[$col] = Carbon::parse($from)->setTimezone(config('app.timezone'))->startOfDay();
            }
        }

        return $dates;
    }

    /**
     * Contracts that have run past their end date and are due a renewal.
     * Supersession by a later contract is checked per row in renewIfDue().
     */
    public function scopeDueForRenewal($query, ?Carbon $today = null)
    {
        $today ??= Carbon::today();

        return $query->whereNull('terminated_on')
            ->whereNotNull('lease_start_date')
            ->whereDate('lease_end_date', '<', $today->toDateString());
    }

    /** SQL twin of successor(): a later contract on the same unit. */
    private static function successorQuery(): \Closure
    {
        return function ($q) {
            $q->selectRaw('1')->from('lease_contracts as newer')
                ->whereColumn('newer.id', '<>', 'lease_contracts.id')
                ->whereRaw('date(newer.lease_start_date) > date(lease_contracts.lease_start_date)')
                ->where(function ($q) {
                    $q->whereColumn('newer.unit_id', 'lease_contracts.unit_id')
                        ->orWhere(function ($q) {
                            $q->whereColumn('newer.unit', 'lease_contracts.unit')
                                ->where('lease_contracts.unit', '<>', '')
                                ->where(function ($q) {
                                    foreach (['property_code', 'property_name'] as $col) {
                                        $q->orWhere(fn ($q) => $q
                                            ->whereColumn("newer.{$col}", "lease_contracts.{$col}")
                                            ->where("lease_contracts.{$col}", '<>', ''));
                                    }
                                });
                        });
                });
        };
    }

    /**
     * Contracts on one unit. The unit link decides; contracts imported without
     * one are matched by unit name within the same building, since most
     * buildings have a flat "13".
     */
    public function scopeForUnit($query, PropertyUnit $unit)
    {
        return $query->where(function ($q) use ($unit) {
            $q->where('lease_contracts.unit_id', $unit->id);

            if (blank($unit->unit_name) || (blank($unit->property_code) && blank($unit->property_name))) {
                return;
            }

            $q->orWhere(fn ($q) => $q
                ->whereNull('lease_contracts.unit_id')
                ->where('lease_contracts.unit', $unit->unit_name)
                ->where(function ($q) use ($unit) {
                    foreach (['property_code', 'property_name'] as $col) {
                        if (filled($unit->{$col})) {
                            $q->orWhere("lease_contracts.{$col}", $unit->{$col});
                        }
                    }
                }));
        });
    }

    /** Load isReplaced() for every row in the same query. */
    public function scopeWithReplaced($query)
    {
        if ($query->getQuery()->columns === null) {
            $query->select('lease_contracts.*');
        }

        $sub = \Illuminate\Support\Facades\DB::query();
        (self::successorQuery())($sub);

        return $query->selectRaw('exists ('.$sub->toSql().') as is_replaced', $sub->getBindings());
    }

    /** Contracts that renew at the end of each term: not terminated, not replaced. */
    public function scopeRolling($query)
    {
        return $query->whereNull('lease_contracts.terminated_on')
            ->whereNotNull('lease_contracts.lease_start_date')
            ->whereNotNull('lease_contracts.lease_end_date')
            ->whereNotExists(self::successorQuery());
    }

    /**
     * Contracts in force at any point from $from to $to. A contract that
     * rolls over counts even when the period lies past its stored end date.
     */
    public function scopeRunningBetween($query, $from, $to)
    {
        return $query->whereDate('lease_contracts.lease_start_date', '<=', Carbon::parse($to)->toDateString())
            ->where(fn ($q) => $q
                ->whereDate('lease_contracts.lease_end_date', '>=', Carbon::parse($from)->toDateString())
                ->orWhere(fn ($q) => $q->rolling()));
    }

    /** Contracts in force on one day (today by default). */
    public function scopeRunningOn($query, $day = null)
    {
        $day ??= Carbon::today();

        return $query->runningBetween($day, $day);
    }

    /** Contracts over by $day for good: terminated or replaced. */
    public function scopeEnded($query, $day = null)
    {
        $day = Carbon::parse($day ?? Carbon::today())->toDateString();

        return $query->whereDate('lease_contracts.lease_end_date', '<', $day)
            ->whereNot(fn ($q) => $q->rolling());
    }

    /**
     * Contracts whose current term, as it stands on $from, ends by $to.
     * Term length varies by contract, so the ones past their stored end date
     * are worked out here rather than in SQL.
     */
    public function scopeTermEndingBetween($query, $from, $to)
    {
        $from = Carbon::parse($from)->startOfDay();
        $to   = Carbon::parse($to)->startOfDay();

        $rolled = static::query()->rolling()
            ->whereDate('lease_end_date', '<', $from->toDateString())
            ->get()
            ->filter(fn (self $lease) => $lease->rollForward($from)['end']->lte($to))
            ->modelKeys();

        return $query->where(fn ($q) => $q
            ->where(fn ($q) => $q
                ->whereDate('lease_contracts.lease_end_date', '>=', $from->toDateString())
                ->whereDate('lease_contracts.lease_end_date', '<=', $to->toDateString()))
            ->orWhereIn('lease_contracts.id', $rolled));
    }

    /**
     * The status in words. A term running out is not the tenant leaving, so
     * the label says which of the two it is.
     */
    protected function statusLabel(): Attribute
    {
        return Attribute::make(get: fn () => match ($this->status) {
            'active'   => 'Active',
            'upcoming' => 'Upcoming',
            'expiring' => $this->renews() ? 'Renews soon' : 'Ending soon',
            default    => match (true) {
                $this->isTerminated() => 'Terminated',
                $this->isReplaced()   => 'Replaced',
                default               => 'Ended',
            },
        });
    }

    protected function status(): Attribute
    {
        return Attribute::make(get: function () {
            $today = Carbon::today();
            $end   = $this->current_end_date;
            if ($end < $today) return 'expired';
            if ($this->lease_start_date > $today) return 'upcoming';
            if ($end <= $today->copy()->addDays(30)) return 'expiring';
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
