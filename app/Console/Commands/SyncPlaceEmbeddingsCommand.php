<?php

namespace App\Console\Commands;

use App\Jobs\GeneratePlaceEmbedding;
use App\Models\Place;
use Illuminate\Console\Command;

class SyncPlaceEmbeddingsCommand extends Command
{
    protected $signature = 'embeddings:sync-places {--place=* : Limit generation to selected place IDs}';

    protected $description = 'Queue missing or changed embeddings for approved and open places';

    public function handle(): int
    {
        $placeIds = collect($this->option('place'))->filter()->map('intval');
        $queued = 0;

        Place::query()
            ->where('status', 'Approved')
            ->where('safety_status', 'open')
            ->when($placeIds->isNotEmpty(), fn ($query) => $query->whereIn('id', $placeIds))
            ->orderBy('id')
            ->select('id')
            ->chunkById(100, function ($places) use (&$queued): void {
                foreach ($places as $place) {
                    GeneratePlaceEmbedding::dispatch($place->id);
                    $queued++;
                }
            });

        $this->info("Queued {$queued} place embedding job(s).");

        return self::SUCCESS;
    }
}
