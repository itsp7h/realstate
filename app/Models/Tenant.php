<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Tenant extends Model
{
    use Auditable;
    protected $fillable = [
        'name',
        'tenant_type',
        'company_name',
        'tenant_code',
        'id_cr_number',
        'phone',
        'email',
        'nationality_country',
        'address',
        'remarks',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $tenant) {
            if (empty($tenant->tenant_code)) {
                $tenant->tenant_code = static::generateCode();
            }
        });
    }

    public static function generateCode(): string
    {
        $last = static::orderByDesc('id')->value('id') ?? 0;
        return 'Tenant-' . str_pad((string) ($last + 1), 5, '0', STR_PAD_LEFT);
    }

    public function auditName(): string
    {
        return $this->name;
    }

    public function leaseContracts(): HasMany
    {
        return $this->hasMany(LeaseContract::class);
    }

    public function activeLease(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(LeaseContract::class)->runningOn();
    }

    /** The next contract, for someone who has signed but not moved in yet. */
    public function upcomingLease(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(LeaseContract::class)
            ->whereDate('lease_start_date', '>', \Carbon\Carbon::today()->toDateString())
            ->orderBy('lease_start_date');
    }

    /** The groups the tenants list can show; the first is where it opens. */
    public const VIEWS = ['current', 'former', 'none', 'all'];

    /**
     * current: in a flat, or signed to move into one.
     * former:  held contracts, and every one is over.
     * none:    on file, but never had a contract.
     */
    public function scopeInView($query, string $view)
    {
        return match ($view) {
            'current' => $query->where(fn ($q) => $q->whereHas('activeLease')->orWhereHas('upcomingLease')),
            'former'  => $query->whereHas('leaseContracts')->whereDoesntHave('activeLease')->whereDoesntHave('upcomingLease'),
            'none'    => $query->whereDoesntHave('leaseContracts'),
            default   => $query,
        };
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function ewaBills(): HasManyThrough
    {
        return $this->hasManyThrough(EwaBill::class, LeaseContract::class);
    }

    public function payments(): HasManyThrough
    {
        return $this->hasManyThrough(Payment::class, Invoice::class);
    }

    public function invoiceNotes(): HasMany
    {
        return $this->hasMany(InvoiceNote::class);
    }
}
