<?php

namespace App\Jobs;

use App\Models\Place;
use App\Services\Embeddings\PlaceEmbeddingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GeneratePlaceEmbedding implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $uniqueFor = 600;

    /** @var array<int, int> */
    public array $backoff = [60, 300];

    public function __construct(public readonly int $placeId) {}

    public function uniqueId(): string
    {
        return implode(':', [
            $this->placeId,
            config('ai.embeddings.model_name'),
            config('ai.embeddings.model_version'),
        ]);
    }

    public function handle(PlaceEmbeddingService $service): void
    {
        $place = Place::query()
            ->whereKey($this->placeId)
            ->where('status', 'Approved')
            ->where('safety_status', 'open')
            ->first();

        if ($place !== null) {
            $service->generate($place);
        }
    }
}
