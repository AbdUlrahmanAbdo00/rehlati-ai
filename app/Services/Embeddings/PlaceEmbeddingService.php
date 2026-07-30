<?php

namespace App\Services\Embeddings;

use App\Contracts\EmbeddingProvider;
use App\Models\Place;
use App\Models\PlaceEmbedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class PlaceEmbeddingService
{
    public function __construct(
        private readonly PlaceEmbeddingDocumentBuilder $documentBuilder,
        private readonly EmbeddingProvider $embeddingProvider,
    ) {}

    public function generate(Place $place): PlaceEmbedding
    {
        $modelName = (string) config('ai.embeddings.model_name');
        $modelVersion = (string) config('ai.embeddings.model_version');
        $documentText = $this->documentBuilder->text($place);
        $contentHash = hash('sha256', $documentText);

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
            $result = $this->embeddingProvider->embed($documentText, $requestUuid);

            return DB::transaction(function () use (
                $embedding,
                $result,
                $modelName,
                $modelVersion,
                $contentHash
            ): PlaceEmbedding {
                $currentPlace = Place::query()
                    ->whereKey($embedding->place_id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $currentHash = $this->documentBuilder->contentHash($currentPlace);

                if (! hash_equals($contentHash, $currentHash)) {
                    $embedding->forceFill([
                        'embedding' => $result['embedding'],
                        'embedding_dimension' => $result['dimension'],
                        'status' => PlaceEmbedding::STATUS_SUPERSEDED,
                        'failure_reason' => null,
                    ])->save();

                    return $embedding->fresh();
                }

                $activeIds = PlaceEmbedding::query()
                    ->where('place_id', $embedding->place_id)
                    ->where('model_name', $modelName)
                    ->where('model_version', $modelVersion)
                    ->where('status', PlaceEmbedding::STATUS_ACTIVE)
                    ->lockForUpdate()
                    ->pluck('id');
                if ($activeIds->isNotEmpty()) {
                    PlaceEmbedding::query()->whereKey($activeIds)->update([
                        'status' => PlaceEmbedding::STATUS_SUPERSEDED,
                    ]);
                }

                $embedding->forceFill([
                    'embedding' => $result['embedding'],
                    'embedding_dimension' => $result['dimension'],
                    'status' => PlaceEmbedding::STATUS_ACTIVE,
                    'failure_reason' => null,
                ])->save();

                return $embedding->fresh();
            });
        } catch (Throwable $exception) {
            $embedding->forceFill([
                'status' => PlaceEmbedding::STATUS_FAILED,
                'failure_reason' => Str::limit($exception->getMessage(), 2000),
            ])->save();

            throw $exception;
        }
    }
}
