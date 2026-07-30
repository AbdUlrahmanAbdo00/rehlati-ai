<?php

namespace App\Console\Commands;

use App\Contracts\PlaceSemanticSearch;
use Illuminate\Console\Command;

class SemanticSearchPlacesCommand extends Command
{
    protected $signature = 'embeddings:semantic-search
        {query : Natural-language place query}
        {--limit=10 : Maximum number of places}
        {--city= : Filter by city}
        {--governorate= : Filter by governorate}
        {--category= : Filter by category}
        {--budget-tier= : Filter by budget tier}';

    protected $description = 'Run exact cosine place search through BGE-M3 and pgvector';

    public function handle(PlaceSemanticSearch $semanticSearch): int
    {
        $filters = collect([
            'city' => $this->option('city'),
            'governorate' => $this->option('governorate'),
            'category' => $this->option('category'),
            'budget_tier' => $this->option('budget-tier'),
        ])->filter(static fn (mixed $value): bool => $value !== null && $value !== '')->all();

        $results = $semanticSearch->search(
            (string) $this->argument('query'),
            (int) $this->option('limit'),
            $filters
        );

        $this->table(
            ['place_id', 'similarity', 'model', 'version', 'method'],
            $results->map(static fn (object $result): array => [
                $result->place_id,
                number_format($result->semantic_similarity, 6),
                $result->model_name,
                $result->model_version,
                $result->retrieval_method,
            ])->all()
        );

        return self::SUCCESS;
    }
}
