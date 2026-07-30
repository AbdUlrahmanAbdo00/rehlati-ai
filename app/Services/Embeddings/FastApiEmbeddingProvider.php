<?php

namespace App\Services\Embeddings;

use App\Contracts\EmbeddingProvider;
use App\Services\AI\InternalAiClient;

class FastApiEmbeddingProvider implements EmbeddingProvider
{
    public function __construct(private readonly InternalAiClient $client) {}

    public function embed(string $text, string $requestUuid): array
    {
        return $this->client->generateEmbedding($text, $requestUuid);
    }

    public function dimensions(): int
    {
        return (int) config('ai.embeddings.dimensions', 1024);
    }

    public function modelName(): string
    {
        return (string) config('ai.embeddings.model_name');
    }

    public function modelVersion(): string
    {
        return (string) config('ai.embeddings.model_version');
    }
}
