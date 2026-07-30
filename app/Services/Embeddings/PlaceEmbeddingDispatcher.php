<?php

namespace App\Services\Embeddings;

use App\Jobs\GeneratePlaceEmbedding;

class PlaceEmbeddingDispatcher
{
    public function dispatch(int $placeId): void
    {
        if (! config('ai.embeddings.auto_refresh', true)) {
            return;
        }

        GeneratePlaceEmbedding::dispatch($placeId);
    }
}
