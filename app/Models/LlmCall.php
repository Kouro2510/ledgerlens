<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LlmCall extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['pii_findings' => 'array', 'created_at' => 'datetime'];
    }
}
