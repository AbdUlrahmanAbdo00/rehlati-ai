<?php

namespace App\Contracts;

interface EmbeddingProvider
{
    /**
     * @return array{embedding: array<int, float>, dimension: int, model_name: string, model_version: string}
     */
    public function embed(string $text, string $requestUuid): array;

    public function dimensions(): int;

    public function modelName(): string;

    public function modelVersion(): string;
}
