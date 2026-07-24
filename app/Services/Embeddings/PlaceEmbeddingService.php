<?php

namespace App\Services\Embeddings;

use App\Models\Place;
use App\Models\PlaceEmbedding;
use App\Services\AI\InternalAiClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class PlaceEmbeddingService
{
    public function __construct(
        private readonly PlaceEmbeddingDocumentBuilder $documentBuilder,
        private readonly InternalAiClient $aiClient,
    ) {}

    public function generate(Place $place): PlaceEmbedding
    {
        $modelName = (string) config('ai.embeddings.model_name');
        $modelVersion = (string) config('ai.embeddings.model_version');
        $contentHash = $this->documentBuilder->contentHash($place);

        $active = PlaceEmbedding::query()
            ->where('place_id', $place->id)
            ->where('model_name', $modelName)
            ->where('model_version', $modelVersion)
            ->where('status', PlaceEmbedding::STATUS_ACTIVE)
            ->first();
        if ($active?->content_hash === $contentHash) {
            return $active;
        }

        $embedding = PlaceEmbedding::query()->firstOrCreate([
            'place_id' => $place->id,
            'model_name' => $modelName,
            'model_version' => $modelVersion,
            'content_hash' => $contentHash,
        ], [
            'document_version' => config('ai.embeddings.document_version'),
            'source_locale' => config('ai.embeddings.source_locale', 'ar-en'),
            'status' => PlaceEmbedding::STATUS_PENDING,
        ]);
        $requestUuid = (string) Str::uuid();
        $embedding->forceFill([
            'status' => PlaceEmbedding::STATUS_PENDING,
            'failure_reason' => null,
            'attempt_count' => $embedding->attempt_count + 1,
            'request_uuid' => $requestUuid,
        ])->save();

        try {
            $result = $this->aiClient->generateEmbedding($this->documentBuilder->text($place), $requestUuid);

            return DB::transaction(function () use ($embedding, $result, $modelName, $modelVersion): PlaceEmbedding {
                PlaceEmbedding::query()
                    ->where('place_id', $embedding->place_id)
                    ->where('model_name', $modelName)
                    ->where('model_version', $modelVersion)
                    ->where('status', PlaceEmbedding::STATUS_ACTIVE)
                    ->lockForUpdate()
                    ->update([
                        'status' => PlaceEmbedding::STATUS_SUPERSEDED,
                        'active_key' => null,
                    ]);

                $embedding->forceFill([
                    'embedding' => $result['embedding'],
                    'embedding_dimension' => $result['dimension'],
                    'status' => PlaceEmbedding::STATUS_ACTIVE,
                    'failure_reason' => null,
                    'active_key' => $this->activeKey($embedding),
                ])->save();

                return $embedding->fresh();
            });
        } catch (Throwable $exception) {
            $embedding->forceFill([
                'status' => PlaceEmbedding::STATUS_FAILED,
                'failure_reason' => Str::limit($exception->getMessage(), 2000),
                'active_key' => null,
            ])->save();

            throw $exception;
        }
    }

    private function activeKey(PlaceEmbedding $embedding): string
    {
        return hash('sha256', implode(':', [
            $embedding->place_id,
            $embedding->model_name,
            $embedding->model_version,
        ]));
    }
}
