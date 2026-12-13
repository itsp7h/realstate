<?php

namespace App\Models\GenUI;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentVersion extends Model
{
    protected $table = 'genui_document_versions';

    protected $fillable = ['document_id', 'version', 'definition', 'definition_hash', 'created_by', 'origin', 'change_summary', 'patch'];

    protected $casts = [
        'definition' => 'array',
        'patch' => 'array',
        'version' => 'integer',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }
}
