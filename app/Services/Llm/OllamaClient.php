<?php

namespace App\Services\Llm;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Thin client for a local Ollama server (https://ollama.com). No SDK: two endpoints are all we need.
 */
class OllamaClient implements ChatClient
{
    public function chat(array $messages, ?array $schema = null): LlmResponse
    {
        $payload = [
            'model' => $this->model(),
            'messages' => $messages,
            'stream' => false,
            // temperature 0: extraction and grounded answers should be repeatable, not creative.
            'options' => ['temperature' => 0, 'num_ctx' => config('llm.ollama.num_ctx')],
        ];
        if ($schema !== null) {
            $payload['format'] = $schema; // structured output: the server constrains decoding to this schema
        }

        $data = $this->post('/api/chat', $payload);

        return new LlmResponse(
            content: (string) ($data['message']['content'] ?? ''),
            provider: $this->provider(),
            model: $this->model(),
            promptTokens: (int) ($data['prompt_eval_count'] ?? 0),
            completionTokens: (int) ($data['eval_count'] ?? 0),
        );
    }

    /**
     * @param  string[]  $texts
     * @return array{vectors: array<int, float[]>, tokens: int}
     */
    public function embed(array $texts): array
    {
        $data = $this->post('/api/embed', [
            'model' => $this->embedModel(),
            'input' => array_values($texts),
        ]);

        $vectors = $data['embeddings'] ?? [];
        if (count($vectors) !== count($texts)) {
            throw new LlmException('Embedding count does not match input count.');
        }

        return ['vectors' => $vectors, 'tokens' => (int) ($data['prompt_eval_count'] ?? 0)];
    }

    /** @return array{reachable: bool, models: string[], error: ?string} */
    public function health(): array
    {
        try {
            $response = Http::baseUrl(config('llm.ollama.base_url'))->timeout(3)->get('/api/tags');
            $models = array_column($response->json('models') ?? [], 'name');

            return ['reachable' => $response->successful(), 'models' => $models, 'error' => null];
        } catch (Throwable $e) {
            return ['reachable' => false, 'models' => [], 'error' => $e->getMessage()];
        }
    }

    public function provider(): string
    {
        return 'local';
    }

    public function model(): string
    {
        return (string) config('llm.ollama.chat_model');
    }

    public function embedModel(): string
    {
        return (string) config('llm.ollama.embed_model');
    }

    private function post(string $path, array $payload): array
    {
        try {
            $response = $this->http()->post($path, $payload);
        } catch (Throwable $e) {
            throw new LlmException('Cannot reach the local model server: '.$e->getMessage(), previous: $e);
        }

        if ($response->failed()) {
            throw new LlmException("Local model server returned HTTP {$response->status()}: ".$response->json('error', 'unknown error'));
        }

        return $response->json() ?? [];
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(config('llm.ollama.base_url'))
            ->timeout(config('llm.ollama.timeout'))
            ->connectTimeout(5)
            ->acceptJson();
    }
}
