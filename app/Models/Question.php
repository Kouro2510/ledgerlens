<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Question extends Model
{
    public const QUEUED = 'queued';
    public const ANSWERED = 'answered';
    public const NO_MATCH = 'no_match';
    public const FAILED = 'failed';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['sources' => 'array', 'top_score' => 'float'];
    }

    public function isPending(): bool
    {
        return $this->status === self::QUEUED;
    }
}
