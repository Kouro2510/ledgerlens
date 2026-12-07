<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Invoice;
use App\Models\Question;
use App\Services\Llm\OllamaClient;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(OllamaClient $ollama): View
    {
        $health = $ollama->health();
        $wanted = [$ollama->model(), $ollama->embedModel()];

        return view('dashboard', [
            'invoiceCounts' => Invoice::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'documentCount' => Document::where('status', Document::READY)->count(),
            'questionCount' => Question::count(),
            'toReview' => Invoice::where('status', Invoice::NEEDS_REVIEW)->latest()->limit(5)->get(),
            'health' => $health,
            // Ollama lists "bge-m3:latest" for a model configured as "bge-m3".
            'missingModels' => array_values(array_filter($wanted, fn (string $model) => ! in_array($model, $health['models'], true)
                && ! in_array($model.':latest', $health['models'], true))),
        ]);
    }
}
