<?php

namespace App\Services\Llm;

use App\Models\LlmCall;
use Closure;
use Throwable;

/**
 * The only door to any model. Two responsibilities:
 *
 *  1. Privacy routing - decide, per call, whether the data may leave the host.
 *  2. Accounting - record every call (tokens, latency, route) so cost and usage are visible.
 *
 * Features never talk to OllamaClient / ExternalClient directly, so the policy cannot be bypassed by accident.
 */
class LlmGateway
{
    public function __construct(
        private readonly OllamaClient $local,
        private readonly ExternalClient $external,
        private readonly PiiScanner $pii,
    ) {}

    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     */
    public function chat(string $feature, Sensitivity $sensitivity, array $messages, ?array $schema = null): LlmResponse
    {
        $findings = $this->pii->scan(implode("\n", array_column($messages, 'content')));
        $decision = $this->decide($sensitivity, $findings);
        $client = $decision->external ? $this->external : $this->local;

        return $this->record(
            ['feature' => $feature, 'kind' => 'chat', 'provider' => $client->provider(), 'model' => $client->model(),
                'sensitivity' => $sensitivity->value, 'route_reason' => $decision->reason, 'pii_findings' => $findings ?: null],
            fn () => $client->chat($messages, $schema),
            fn (LlmResponse $r) => [$r->promptTokens, $r->completionTokens],
        );
    }

    /**
     * Embeddings are always computed locally: every chunk of every document passes through here,
     * and a local embedding model is small enough that there is no reason to send that corpus anywhere.
     *
     * @param  string[]  $texts
     * @return array<int, float[]>
     */
    public function embed(string $feature, array $texts): array
    {
        $result = $this->record(
            ['feature' => $feature, 'kind' => 'embed', 'provider' => 'local', 'model' => $this->local->embedModel(),
                'sensitivity' => Sensitivity::Confidential->value, 'route_reason' => 'embeddings_always_local', 'pii_findings' => null],
            fn () => $this->local->embed($texts),
            fn (array $r) => [$r['tokens'], 0],
        );

        return $result['vectors'];
    }

    /**
     * The whole privacy policy, in one pure function.
     * Data goes out only if ALL of these hold; anything else stays on the local model.
     *
     * @param  array<string, int>  $piiFindings
     */
    public function decide(Sensitivity $sensitivity, array $piiFindings): RouteDecision
    {
        if (! $this->external->isConfigured()) {
            return new RouteDecision(false, 'external_disabled');
        }
        if ($sensitivity !== Sensitivity::Public) {
            return new RouteDecision(false, 'sensitivity_'.$sensitivity->value);
        }
        if ($piiFindings !== []) {
            return new RouteDecision(false, 'identifiers_detected');
        }

        return new RouteDecision(true, 'public_and_clean');
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $call
     * @param  Closure(T): array{0: int, 1: int}  $usage
     * @return T
     */
    private function record(array $attributes, Closure $call, Closure $usage): mixed
    {
        $startedAt = hrtime(true);
        try {
            $result = $call();
        } catch (Throwable $e) {
            LlmCall::create($attributes + [
                'latency_ms' => $this->elapsedMs($startedAt),
                'status' => 'failed',
                'error' => mb_substr($e->getMessage(), 0, 500),
            ]);
            throw $e;
        }

        [$promptTokens, $completionTokens] = $usage($result);
        LlmCall::create($attributes + [
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'latency_ms' => $this->elapsedMs($startedAt),
            'status' => 'ok',
        ]);

        return $result;
    }

    private function elapsedMs(int $startedAt): int
    {
        return (int) ((hrtime(true) - $startedAt) / 1_000_000);
    }
}
