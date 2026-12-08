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
        'tags', 'is_favorite', 'origin', 'client_name', 'thumbnail_path', 'last_presented_at', 'archived_at',
    ];

    protected $casts = [
        'tags' => 'array',
        'is_favorite' => 'boolean',
        'current_version' => 'integer',
        'last_presented_at' => 'datetime',
        'archived_at' => 'datetime',
    ];

    public function isArchived(): bool
    {
        return $this->status === 'archived';
    }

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

    public const SORTS = ['updated' => 'updated_at', 'created' => 'created_at', 'title' => 'title', 'presented' => 'last_presented_at'];

    /**
     * Library filters, applied in the query (search, kind, mode, favourites)
     * with a whitelisted sort. Archived documents are never listed.
     *
     * @param  array{search?:string, kind?:string, mode?:string, favorite?:bool, sort?:string, dir?:string}  $f
     */
    public function scopeLibrary($query, array $f)
    {
        // "Deleted" reports are archived, never erased, so they can be found and restored.
        ($f['status'] ?? null) === 'deleted' ? $query->where('status', 'archived') : $query->where('status', '!=', 'archived');
        if (($f['search'] ?? '') !== '') {
            $term = '%'.$f['search'].'%';   // bound as a parameter; a typed % only widens the user's own search
            $query->where(fn ($q) => $q->where('title', 'like', $term)->orWhere('description', 'like', $term));
        }
        if (! empty($f['kind'])) {
            $query->where('kind', $f['kind']);
        }
        if (! empty($f['mode'])) {
            $query->where('mode', $f['mode']);
        }
        if (! empty($f['favorite'])) {
            $query->where('is_favorite', true);
        }
        $column = self::SORTS[$f['sort'] ?? 'updated'] ?? 'updated_at';
        $dir = ($f['dir'] ?? ($column === 'title' ? 'asc' : 'desc')) === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($column, $dir)->orderBy('id');
    }
}
