<?php

namespace App\Models\GenUI;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DisplayEvent extends Model
{
    protected $table = 'genui_display_events';

    protected $fillable = [
        'display_id', 'seq', 'type', 'document_id', 'version', 'payload', 'status', 'idempotency_key',
        'diagnostics', 'delivered_at', 'acknowledged_at', 'completed_at', 'expires_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'diagnostics' => 'array',
        'seq' => 'integer',
        'version' => 'integer',
        'delivered_at' => 'datetime',
        'acknowledged_at' => 'datetime',
        'completed_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function display(): BelongsTo
    {
        return $this->belongsTo(Display::class, 'display_id');
    }
}
