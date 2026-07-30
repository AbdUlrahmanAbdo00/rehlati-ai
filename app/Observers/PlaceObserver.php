<?php

namespace App\Observers;

use App\Models\Place;
use App\Services\Embeddings\PlaceEmbeddingDispatcher;

class PlaceObserver
{
    private const SEMANTIC_FIELDS = [
        'name_ar',
        'name_en',
        'description_ar',
        'description_en',
        'category',
        'sub_category',
        'sub_category_ar',
        'city',
        'governorate',
        'area_type',
        'cultural_vibe',
        'scores',
        'group_suitability',
        'best_seasons',
        'best_time_of_day',
        'status',
        'safety_status',
    ];

    public function __construct(private readonly PlaceEmbeddingDispatcher $dispatcher) {}

    public function created(Place $place): void
    {
        $this->dispatcher->dispatch($place->id);
    }

    public function updated(Place $place): void
    {
        if ($place->wasChanged(self::SEMANTIC_FIELDS)) {
            $this->dispatcher->dispatch($place->id);
        }
    }
}
