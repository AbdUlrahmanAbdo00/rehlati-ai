<?php

namespace App\Console\Commands;

use App\Contracts\EmbeddingProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class InspectEmbeddingCommand extends Command
{
    protected $signature = 'embeddings:inspect
        {text : Text to embed}
        {--full : Print the full embedding vector}
        {--preview=8 : Number of vector values to show when --full is not used}';

    protected $description = 'Generate and inspect a raw embedding without running recommendation ranking';

    public function handle(EmbeddingProvider $embeddingProvider): int
    {
        $text = trim((string) $this->argument('text'));
        if ($text === '') {
            $this->error('The text argument cannot be empty.');

            return self::FAILURE;
        }

        $requestUuid = (string) Str::uuid();
        $result = $embeddingProvider->embed($text, $requestUuid);
        $embedding = $result['embedding'];
        $previewCount = max(1, (int) $this->option('preview'));

        $payload = [
            'request_uuid' => $requestUuid,
            'text' => $text,
            'model_name' => $result['model_name'],
            'model_version' => $result['model_version'],
            'dimensions' => $result['dimension'],
            'contract' => config('ai.embeddings.contract', 'embedding_v1'),
        ];

        if ($this->option('full')) {
            $payload['embedding'] = array_map(static fn (float $value): float => round($value, 6), $embedding);
        } else {
            $payload['embedding_preview'] = array_map(
                static fn (float $value): float => round($value, 6),
                array_slice($embedding, 0, $previewCount)
            );
            $payload['preview_count'] = min($previewCount, count($embedding));
        }

        $this->line("request_uuid={$requestUuid}");
        $this->line("model_name={$result['model_name']}");
        $this->line("model_version={$result['model_version']}");
        $this->line("dimensions={$result['dimension']}");

        if ($this->option('full')) {
            $this->line('embedding='.json_encode($payload['embedding'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } else {
            $this->line('embedding_preview='.json_encode($payload['embedding_preview'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $this->line("preview_count={$payload['preview_count']}");
        }

        $this->line(json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }
}
