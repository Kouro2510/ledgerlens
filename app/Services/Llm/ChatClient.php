<?php

namespace App\Services\Llm;

interface ChatClient
{
    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     * @param  array<string, mixed>|null  $schema  JSON Schema the answer must follow
     */
    public function chat(array $messages, ?array $schema = null): LlmResponse;

    public function provider(): string;

    public function model(): string;
}
