<?php

namespace App\Http\Controllers;

use App\Jobs\AnswerQuestion;
use App\Models\Document;
use App\Models\Question;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class QuestionController extends Controller
{
    public function index(): View
    {
        return view('questions.index', [
            'questions' => Question::latest('id')->paginate(15),
            'readyDocuments' => Document::where('status', Document::READY)->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $request->validate(['question' => ['required', 'string', 'min:3', 'max:1000']]);

        $question = Question::create([
            'user_id' => $request->user()->id,
            'question' => trim($input['question']),
            'status' => Question::QUEUED,
        ]);
        AnswerQuestion::dispatch($question->id);

        return redirect()->route('questions.show', $question);
    }

    public function show(Question $question): View
    {
        return view('questions.show', ['question' => $question]);
    }

    public function status(Question $question): JsonResponse
    {
        return response()->json(['status' => $question->status, 'pending' => $question->isPending()]);
    }
}
