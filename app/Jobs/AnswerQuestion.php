<?php

namespace App\Jobs;

use App\Models\Question;
use App\Services\Knowledge\QuestionAnswerer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class AnswerQuestion implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 1;

    public function __construct(public int $questionId) {}

    public function handle(QuestionAnswerer $answerer): void
    {
        $question = Question::find($this->questionId);
        if ($question?->isPending()) {
            $answerer->answer($question);
        }
    }

    public function failed(?Throwable $e): void
    {
        Question::whereKey($this->questionId)->update([
            'status' => Question::FAILED,
            'error' => mb_substr($e?->getMessage() ?? 'Unknown error', 0, 1000),
        ]);
    }
}
