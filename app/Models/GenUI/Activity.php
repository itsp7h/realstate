<?php

namespace App\Models\GenUI;

use Illuminate\Database\Eloquent\Model;

class Activity extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'genui_activity';

    protected $fillable = ['user_id', 'document_id', 'display_id', 'channel', 'action', 'outcome', 'details', 'duration_ms', 'ip'];

    protected $casts = ['details' => 'array'];
}
