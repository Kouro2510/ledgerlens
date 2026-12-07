<?php

namespace App\Jobs;

use App\Models\Document;
use App\Services\Knowledge\KnowledgeBase;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class IndexDocument implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 1;

    public function __construct(public int $documentId) {}

    public function handle(KnowledgeBase $knowledge): void
    {
        if ($document = Document::find($this->documentId)) {
            $knowledge->index($document);
        }
    }

    public function failed(?Throwable $e): void
    {
        Document::whereKey($this->documentId)->update([
            'status' => Document::FAILED,
            'error' => mb_substr($e?->getMessage() ?? 'Unknown error', 0, 1000),
        ]);
    }
}
