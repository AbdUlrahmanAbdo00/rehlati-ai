<?php

namespace App\Jobs;

use App\Models\Place;
use App\Models\PlaceEmbedding;
use App\Services\Embeddings\PlaceEmbeddingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class GeneratePlaceEmbedding implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $uniqueFor = 600;

    public int $timeout = 300;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 60];

    public function __construct(public readonly int $placeId)
    {
        $this->onQueue('embeddings');
        $this->afterCommit();
    }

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
            $startedAt = microtime(true);

            try {
                $embedding = $service->generate($place);
                Log::info('place_embedding.generated', [
                    'place_id' => $this->placeId,
                    'embedding_id' => $embedding->id,
                    'dimensions' => $embedding->embedding_dimension,
                    'content_hash' => $embedding->content_hash,
                    'model_name' => $embedding->model_name,
                    'model_version' => $embedding->model_version,
                    'status' => $embedding->status,
                    'attempt' => $this->attempts(),
                    'max_attempts' => $this->tries,
                    'request_uuid' => $embedding->request_uuid,
                    'job_uuid' => $this->jobUuid(),
                    'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                ]);

                if ($embedding->status === PlaceEmbedding::STATUS_SUPERSEDED) {
                    self::dispatch($this->placeId);
                }
            } catch (Throwable $exception) {
                Log::warning('place_embedding.failed', [
                    'place_id' => $this->placeId,
                    'attempt' => $this->attempts(),
                    'max_attempts' => $this->tries,
                    'request_uuid' => PlaceEmbedding::query()
                        ->where('place_id', $this->placeId)
                        ->latest('id')
                        ->value('request_uuid'),
                    'job_uuid' => $this->jobUuid(),
                    'model_name' => config('ai.embeddings.model_name'),
                    'model_version' => config('ai.embeddings.model_version'),
                    'failure_reason' => $exception->getMessage(),
                    'http_status' => null,
                    'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                ]);

                throw $exception;
            }
        }
    }

    private function jobUuid(): ?string
    {
        return $this->job !== null && method_exists($this->job, 'uuid')
            ? $this->job->uuid()
            : null;
    }
}
