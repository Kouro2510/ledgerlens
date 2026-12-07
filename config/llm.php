<?php

return [

    /*
    | Local model server. Everything confidential is processed here and never leaves the host.
    */
    'ollama' => [
        'base_url' => env('OLLAMA_BASE_URL', 'http://ollama:11434'),
        'chat_model' => env('OLLAMA_CHAT_MODEL', 'qwen2.5:3b'),
        'embed_model' => env('OLLAMA_EMBED_MODEL', 'bge-m3'),
        'timeout' => (int) env('OLLAMA_TIMEOUT', 600),
        'num_ctx' => (int) env('OLLAMA_NUM_CTX', 8192),
    ],

    /*
    | Optional OpenAI-compatible external API. Off by default. Even when enabled, the gateway
    | only uses it for data classified as public that contains no detected personal data.
    */
    'external' => [
        'enabled' => (bool) env('LLM_EXTERNAL_ENABLED', false),
        'base_url' => env('LLM_EXTERNAL_BASE_URL', ''),
        'api_key' => env('LLM_EXTERNAL_API_KEY', ''),
        'model' => env('LLM_EXTERNAL_MODEL', ''),
        'timeout' => (int) env('LLM_EXTERNAL_TIMEOUT', 60),
    ],

    /*
    | Reference price (USD per million tokens) used only on the usage page to answer
    | "what would this workload have cost on a hosted API?". Set it to the vendor you compare against.
    */
    'reference_price' => [
        'input_per_mtok' => (float) env('LLM_REF_PRICE_INPUT', 0.15),
        'output_per_mtok' => (float) env('LLM_REF_PRICE_OUTPUT', 0.60),
    ],

    'invoice' => [
        'max_chars' => (int) env('INVOICE_MAX_CHARS', 8000),
    ],

    'rag' => [
        'chunk_size' => (int) env('RAG_CHUNK_SIZE', 900),
        'chunk_overlap' => (int) env('RAG_CHUNK_OVERLAP', 150),
        'top_k' => (int) env('RAG_TOP_K', 4),
        // Below this cosine similarity nothing is sent to the model; the user gets "not in the documents".
        'min_score' => (float) env('RAG_MIN_SCORE', 0.45),
    ],
];
