<?php

namespace App\Observers;

use App\Models\PlaceDemographic;
use App\Services\Embeddings\PlaceEmbeddingDispatcher;

class PlaceDemographicObserver
{
    public function __construct(private readonly PlaceEmbeddingDispatcher $dispatcher) {}

    public function saved(PlaceDemographic $demographic): void
    {
        $this->dispatcher->dispatch($demographic->place_id);
    }

    public function deleted(PlaceDemographic $demographic): void
    {
        $this->dispatcher->dispatch($demographic->place_id);
    }
}
