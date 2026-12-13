<?php

namespace App\Models\GenUI;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Display extends Model
{
    use HasUlids;

    protected $table = 'genui_displays';

    protected $fillable = [
        'user_id', 'secret_hash', 'name', 'device', 'client', 'viewport_w', 'viewport_h', 'capabilities',
        'is_default', 'is_shared', 'last_seq', 'context', 'last_seen_at', 'expires_at',
    ];

    protected $hidden = ['secret_hash'];

    protected $casts = [
        'capabilities' => 'array',
        'context' => 'array',
        'is_default' => 'boolean',
        'is_shared' => 'boolean',
        'last_seq' => 'integer',
        'last_seen_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(DisplayEvent::class, 'display_id');
    }

    public function isOnline(): bool
    {
        $ttl = (int) config('genui.display.heartbeat_ttl_seconds', 45);

        return $this->last_seen_at !== null && $this->last_seen_at->gt(now()->subSeconds($ttl))
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function scopeOnline($query)
    {
        return $query->where('last_seen_at', '>', now()->subSeconds((int) config('genui.display.heartbeat_ttl_seconds', 45)))
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function summary(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'device' => $this->device,
            'online' => $this->isOnline(),
            'is_default' => $this->is_default,
            'viewport' => $this->viewport_w ? ['width' => $this->viewport_w, 'height' => $this->viewport_h] : null,
            'last_seen_at' => $this->last_seen_at?->toAtomString(),
            'showing' => $this->context['presentations'] ?? [],
        ];
    }
}
