<?php

namespace App\Models\GenUI;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A GenUI report or deck. The definition itself lives in versions; this row
 * is identity, ownership and library metadata.
 */
class Document extends Model
{
    use HasUlids;

    protected $table = 'genui_documents';

    protected $fillable = [
        'kind', 'user_id', 'title', 'description', 'status', 'mode', 'current_version',
        'tags', 'is_favorite', 'origin', 'client_name', 'thumbnail_path', 'last_presented_at',
    ];

    protected $casts = [
        'tags' => 'array',
        'is_favorite' => 'boolean',
        'current_version' => 'integer',
        'last_presented_at' => 'datetime',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class, 'document_id');
    }

    public function currentVersion(): HasOne
    {
        return $this->hasOne(DocumentVersion::class, 'document_id')->where('version', $this->current_version);
    }

    public function version(?int $version = null): ?DocumentVersion
    {
        return $this->versions()->where('version', $version ?? $this->current_version)->first();
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(Snapshot::class, 'document_id');
    }

    public function exports(): HasMany
    {
        return $this->hasMany(Export::class, 'document_id');
    }

    public function isDeck(): bool
    {
        return $this->kind === 'deck';
    }

    public function scopeOwnedBy($query, User $user)
    {
        return $query->where('user_id', $user->id);
    }
}
