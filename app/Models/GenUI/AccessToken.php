<?php

namespace App\Models\GenUI;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** A personal MCP token. Only its SHA-256 is stored; the plain token is shown once. */
class AccessToken extends Model
{
    protected $table = 'genui_access_tokens';

    protected $fillable = ['user_id', 'name', 'token_hash', 'prefix', 'abilities', 'last_used_at', 'last_used_ip', 'expires_at', 'revoked_at'];

    protected $hidden = ['token_hash'];

    protected $casts = [
        'abilities' => 'array',
        'last_used_at' => 'datetime',
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array{0: self, 1: string} the model and the plain-text token */
    public static function issue(User $user, string $name, ?int $ttlDays = null): array
    {
        $plain = config('genui.mcp.token_prefix', 'genui_').Str::random(48);
        $ttlDays ??= (int) config('genui.mcp.token_ttl_days', 90);

        $token = static::create([
            'user_id' => $user->id,
            'name' => $name,
            'token_hash' => hash('sha256', $plain),
            'prefix' => substr($plain, 0, 12),
            // Every key expires; 0 or less falls back to the configured lifetime.
            'expires_at' => now()->addDays($ttlDays > 0 ? $ttlDays : max(1, (int) config('genui.mcp.token_ttl_days', 90))),
        ]);

        return [$token, $plain];
    }

    public static function findActive(string $plain): ?self
    {
        if ($plain === '' || strlen($plain) > 200) {
            return null;
        }
        $token = static::with('user')->where('token_hash', hash('sha256', $plain))->first();
        if ($token === null || $token->revoked_at !== null || ($token->expires_at !== null && $token->expires_at->isPast())) {
            return null;
        }

        return $token;
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
