<?php

namespace App\Models;

use App\Services\Llm\Sensitivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Document extends Model
{
    public const QUEUED = 'queued';
    public const READY = 'ready';
    public const FAILED = 'failed';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['sensitivity' => Sensitivity::class];
    }

    public function chunks(): HasMany
    {
        return $this->hasMany(DocumentChunk::class)->orderBy('position');
    }
}
