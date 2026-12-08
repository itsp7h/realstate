<?php

namespace App\Models\GenUI;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Resolved data frozen at a point in time: every page of an export reads this. */
class Snapshot extends Model
{
    use HasUlids;

    protected $table = 'genui_snapshots';

    protected $fillable = ['document_id', 'version', 'data', 'data_hash', 'data_as_of', 'branding', 'created_by', 'reason'];

    protected $casts = [
        'data' => 'array',
        'branding' => 'array',
        'data_as_of' => 'datetime',
        'version' => 'integer',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function exports(): HasMany
    {
        return $this->hasMany(Export::class, 'snapshot_id');
    }
}
