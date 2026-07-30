<?php

namespace App\Services\AI;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class InternalAiClient
{
    /**
     * @return array{embedding: array<int, float>, dimension: int, model_name: string, model_version: string}
     */
    public function generateEmbedding(string $text, string $requestUuid): array
    {
        $serviceKey = (string) config('ai.service.key');
        if ($serviceKey === '') {
            throw new RuntimeException('AI_SERVICE_KEY is not configured.');
        }

        try {
            $response = Http::baseUrl((string) config('ai.service.base_url'))
                ->acceptJson()
                ->withHeaders([
                    'X-Service-Key' => $serviceKey,
                    'X-Request-UUID' => $requestUuid,
                ])
                ->connectTimeout((int) config('ai.service.connect_timeout', 2))
                ->timeout((int) config('ai.service.embedding_timeout', 30))
                ->post('/internal/embeddings/generate', [
                    'contract_version' => config('ai.embeddings.contract', 'embedding_v1'),
                    'request_uuid' => $requestUuid,
                    'model_name' => config('ai.embeddings.model_name'),
                    'model_version' => config('ai.embeddings.model_version'),
                    'text' => $text,
                ]);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('AI embedding service is unavailable.', previous: $exception);
        }

        if (! $response->successful()) {
            throw new RuntimeException("AI embedding service returned HTTP {$response->status()}.");
        }

        $data = $response->json();
        $embedding = $data['embedding'] ?? null;
        $dimension = $data['dimension'] ?? null;
        $expectedDimensions = (int) config('ai.embeddings.dimensions', 1024);
        $expectedModelName = (string) config('ai.embeddings.model_name');
        $expectedModelVersion = (string) config('ai.embeddings.model_version');
        if (($data['contract_version'] ?? null) !== config('ai.embeddings.contract', 'embedding_v1')
            || ($data['request_uuid'] ?? null) !== $requestUuid
            || ($data['model_name'] ?? null) !== $expectedModelName
            || ($data['model_version'] ?? null) !== $expectedModelVersion
            || ! is_array($embedding)
            || ! is_int($dimension)
            || $dimension !== $expectedDimensions
            || count($embedding) !== $dimension
            || collect($embedding)->contains(
                fn ($value): bool => ! is_numeric($value) || ! is_finite((float) $value)
            )) {
            throw new RuntimeException('AI embedding service returned an invalid embedding_v1 response.');
        }

        return [
            'embedding' => array_map('floatval', $embedding),
            'dimension' => $dimension,
            'model_name' => $expectedModelName,
            'model_version' => $expectedModelVersion,
        ];
    }
}
