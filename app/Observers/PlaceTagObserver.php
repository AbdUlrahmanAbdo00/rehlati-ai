<?php

namespace App\Observers;

use App\Models\PlaceTag;
use App\Services\Embeddings\PlaceEmbeddingDispatcher;

class PlaceTagObserver
{
    public function __construct(private readonly PlaceEmbeddingDispatcher $dispatcher) {}

    public function saved(PlaceTag $tag): void
    {
        $this->dispatcher->dispatch($tag->place_id);
    }

    public function deleted(PlaceTag $tag): void
    {
        $this->dispatcher->dispatch($tag->place_id);
    }
}
