<?php

namespace App\Services\Llm;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Optional hosted model behind an OpenAI-compatible /chat/completions endpoint.
 * Only ever reached through LlmGateway, which decides whether the data is allowed to leave.
 */
class ExternalClient implements ChatClient
{
    public function chat(array $messages, ?array $schema = null): LlmResponse
    {
        $payload = ['model' => $this->model(), 'messages' => $messages, 'temperature' => 0];
        if ($schema !== null) {
            $payload['response_format'] = [
                'type' => 'json_schema',
                'json_schema' => ['name' => 'answer', 'schema' => $schema],
            ];
        }

        try {
            $response = Http::baseUrl(config('llm.external.base_url'))
                ->withToken(config('llm.external.api_key'))
                ->timeout(config('llm.external.timeout'))
                ->acceptJson()
                ->post('/chat/completions', $payload);
        } catch (Throwable $e) {
            throw new LlmException('Cannot reach the external model API: '.$e->getMessage(), previous: $e);
        }

        if ($response->failed()) {
            throw new LlmException("External model API returned HTTP {$response->status()}.");
        }

        return new LlmResponse(
            content: (string) $response->json('choices.0.message.content', ''),
            provider: $this->provider(),
            model: $this->model(),
            promptTokens: (int) $response->json('usage.prompt_tokens', 0),
            completionTokens: (int) $response->json('usage.completion_tokens', 0),
        );
    }

    public function isConfigured(): bool
    {
        return config('llm.external.enabled')
            && filled(config('llm.external.base_url'))
            && filled(config('llm.external.api_key'))
            && filled(config('llm.external.model'));
    }

    public function provider(): string
    {
        return 'external';
    }

    public function model(): string
    {
        return (string) config('llm.external.model');
    }
}
