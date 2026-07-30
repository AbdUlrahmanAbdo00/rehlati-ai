<?php

namespace App\Console\Commands;

use App\Jobs\GeneratePlaceEmbedding;
use App\Models\Place;
use App\Models\PlaceEmbedding;
use App\Services\Embeddings\PlaceEmbeddingDocumentBuilder;
use Illuminate\Console\Command;

class SyncPlaceEmbeddingsCommand extends Command
{
    protected $signature = 'embeddings:sync-places
        {--place=* : Limit generation to selected place IDs}
        {--batch=100 : Number of places loaded per database chunk}
        {--after-id=0 : Resume after this place ID}';

    protected $description = 'Queue missing or changed embeddings for approved and open places';

    public function handle(PlaceEmbeddingDocumentBuilder $documentBuilder): int
    {
        $placeIds = collect($this->option('place'))->filter()->map('intval');
        $batchSize = max(1, min(1000, (int) $this->option('batch')));
        $afterId = max(0, (int) $this->option('after-id'));
        $modelName = (string) config('ai.embeddings.model_name');
        $modelVersion = (string) config('ai.embeddings.model_version');
        $queued = 0;
        $skipped = 0;

        Place::query()
            ->where('status', 'Approved')
            ->where('safety_status', 'open')
            ->where('id', '>', $afterId)
            ->when($placeIds->isNotEmpty(), fn ($query) => $query->whereIn('id', $placeIds))
            ->orderBy('id')
            ->with(['tags', 'demographics'])
            ->chunkById($batchSize, function ($places) use (
                &$queued,
                &$skipped,
                $documentBuilder,
                $modelName,
                $modelVersion
            ): void {
                foreach ($places as $place) {
                    $contentHash = $documentBuilder->contentHash($place);
                    $isCurrent = PlaceEmbedding::query()
                        ->where('place_id', $place->id)
                        ->where('model_name', $modelName)
                        ->where('model_version', $modelVersion)
                        ->where('content_hash', $contentHash)
                        ->where('status', PlaceEmbedding::STATUS_ACTIVE)
                        ->exists();
                    if ($isCurrent) {
                        $skipped++;

                        continue;
                    }

                    GeneratePlaceEmbedding::dispatch($place->id);
                    $queued++;
                }
            });

        $this->info("Queued {$queued} place embedding job(s); skipped {$skipped} current place(s).");

        return self::SUCCESS;
    }
}
