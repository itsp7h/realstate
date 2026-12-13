<?php

namespace App\Models\GenUI;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Export extends Model
{
    use HasUlids;

    protected $table = 'genui_exports';

    protected $fillable = [
        'document_id', 'user_id', 'snapshot_id', 'version', 'format', 'language', 'options', 'status', 'progress',
        'stage', 'path', 'filename', 'mime', 'bytes', 'checksum', 'error', 'metrics', 'is_stale',
        'started_at', 'finished_at', 'expires_at',
    ];

    protected $casts = [
        'options' => 'array',
        'metrics' => 'array',
        'progress' => 'integer',
        'bytes' => 'integer',
        'version' => 'integer',
        'is_stale' => 'boolean',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'snapshot_id');
    }

    public function isDone(): bool
    {
        return $this->status === 'done';
    }

    public function summary(): array
    {
        return [
            'export_id' => $this->id,
            'format' => $this->format,
            'language' => $this->language,
            'status' => $this->status,
            'progress' => $this->progress,
            'stage' => $this->stage,
            'filename' => $this->filename,
            'bytes' => $this->bytes,
            'error' => $this->error,
            'version' => $this->version,
            'stale' => $this->is_stale,
            'download_url' => $this->isDone() ? route('genui.exports.download', $this) : null,
            'created_at' => $this->created_at?->toAtomString(),
            'finished_at' => $this->finished_at?->toAtomString(),
        ];
    }
}
