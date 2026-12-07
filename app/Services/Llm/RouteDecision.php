<?php

namespace App\Services\Llm;

final readonly class RouteDecision
{
    public function __construct(
        public bool $external,
        public string $reason,
    ) {}
}
