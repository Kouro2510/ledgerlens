<?php

namespace App\Services\Llm;

final readonly class LlmResponse
{
    public function __construct(
        public string $content,
        public string $provider,
        public string $model,
        public int $promptTokens = 0,
        public int $completionTokens = 0,
    ) {}

    /** Decode a JSON answer, or fail loudly: a half-parsed invoice is worse than a failed job. */
    public function json(): array
    {
        $data = json_decode($this->content, true);
        if (! is_array($data)) {
            throw new LlmException('Model did not return valid JSON.');
        }

        return $data;
    }
}
