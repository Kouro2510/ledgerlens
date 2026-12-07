<?php

namespace App\Http\Controllers;

use App\Models\LlmCall;
use App\Services\Llm\ExternalClient;
use App\Services\Llm\OllamaClient;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Answers three questions a manager asks about an AI feature:
 * how much is it used, did anything leave the building, and what would it cost on a hosted API.
 */
class UsageController extends Controller
{
    private const PERIODS = [7, 30, 90];

    public function __invoke(Request $request, OllamaClient $ollama, ExternalClient $external): View
    {
        $days = in_array((int) $request->query('days'), self::PERIODS, true) ? (int) $request->query('days') : 30;
        $calls = fn () => LlmCall::query()->where('created_at', '>=', now()->subDays($days));

        $byFeature = $calls()
            ->selectRaw("feature, provider, count(*) as calls, sum(case when status = 'failed' then 1 else 0 end) as failed")
            ->selectRaw('sum(prompt_tokens) as prompt_tokens, sum(completion_tokens) as completion_tokens, avg(latency_ms) as avg_latency_ms')
            ->groupBy('feature', 'provider')
            ->orderBy('feature')
            ->get();

        $promptTokens = (int) $byFeature->sum('prompt_tokens');
        $completionTokens = (int) $byFeature->sum('completion_tokens');

        return view('usage', [
            'days' => $days,
            'periods' => self::PERIODS,
            'byFeature' => $byFeature,
            'byReason' => $calls()->selectRaw('route_reason, provider, count(*) as calls')
                ->groupBy('route_reason', 'provider')->orderByDesc('calls')->get(),
            'totalCalls' => (int) $byFeature->sum('calls'),
            'externalCalls' => (int) $byFeature->where('provider', 'external')->sum('calls'),
            'promptTokens' => $promptTokens,
            'completionTokens' => $completionTokens,
            'referenceCost' => $promptTokens / 1_000_000 * config('llm.reference_price.input_per_mtok')
                + $completionTokens / 1_000_000 * config('llm.reference_price.output_per_mtok'),
            'recent' => LlmCall::latest('id')->limit(30)->get(),
            'health' => $ollama->health(),
            'chatModel' => $ollama->model(),
            'embedModel' => $ollama->embedModel(),
            'externalConfigured' => $external->isConfigured(),
        ]);
    }
}
