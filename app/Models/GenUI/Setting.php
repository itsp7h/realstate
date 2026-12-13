<?php

namespace App\Models\GenUI;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $table = 'genui_settings';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value', 'updated_by'];

    protected $casts = ['value' => 'array'];
}
