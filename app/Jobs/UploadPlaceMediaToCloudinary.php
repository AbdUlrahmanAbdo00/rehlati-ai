<?php

namespace App\Jobs;

use App\Models\PlaceMedia;
use App\Services\Media\CloudinaryVideoService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class UploadPlaceMediaToCloudinary implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $uniqueFor = 600;

    public int $timeout = 300;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 60];

    public function __construct(public readonly int $placeMediaId)
    {
        $this->onQueue('default');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->placeMediaId;
    }

    public function handle(CloudinaryVideoService $cloudinary): void
    {
        $media = PlaceMedia::query()->find($this->placeMediaId);

        if (! $media || $media->status === PlaceMedia::STATUS_READY) {
            return;
        }

        $startedAt = microtime(true);

        try {
            $result = $cloudinary->uploadRemoteVideo(
                $media->source_url,
                $media->cloudinary_public_id ?: null,
                [
                    'folder' => config('services.cloudinary.folder', 'rehlati/place-media'),
                    'public_id' => $media->cloudinary_public_id ?: $this->publicId($media->id),
                ]
            );

            $media->forceFill([
                'provider' => $result['provider'],
                'cloudinary_public_id' => $result['public_id'],
                'cloudinary_secure_url' => $result['secure_url'],
                'thumbnail_url' => $result['thumbnail_url'],
                'duration_seconds' => $result['duration_seconds'],
                'bytes' => $result['bytes'],
                'status' => PlaceMedia::STATUS_READY,
                'failure_reason' => null,
                'provider_meta' => $result['raw'],
                'uploaded_at' => now(),
            ])->save();

            Log::info('place_media.uploaded', [
                'place_media_id' => $media->id,
                'place_id' => $media->place_id,
                'public_id' => $result['public_id'],
                'duration_seconds' => $result['duration_seconds'],
                'bytes' => $result['bytes'],
                'job_uuid' => $this->jobUuid(),
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ]);
        } catch (Throwable $exception) {
            $media->forceFill([
                'status' => PlaceMedia::STATUS_FAILED,
                'failure_reason' => str($exception->getMessage())->limit(2000)->toString(),
            ])->save();

            Log::warning('place_media.upload_failed', [
                'place_media_id' => $media->id,
                'place_id' => $media->place_id,
                'attempt' => $this->attempts(),
                'max_attempts' => $this->tries,
                'job_uuid' => $this->jobUuid(),
                'failure_reason' => $exception->getMessage(),
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ]);

            throw $exception;
        }
    }

    private function publicId(int $id): string
    {
        return 'place-media/'.$id.'/'.now()->format('YmdHis');
    }

    private function jobUuid(): ?string
    {
        return $this->job !== null && method_exists($this->job, 'uuid')
            ? $this->job->uuid()
            : null;
    }
}
