<?php

namespace App\Services\Embeddings;

use App\Contracts\EmbeddingProvider;
use App\Contracts\PlaceSemanticSearch;
use App\Models\PlaceEmbedding;
use App\ValueObjects\EmbeddingVector;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class PlaceSemanticSearchService implements PlaceSemanticSearch
{
    private const FILTERS = [
        'city' => 'places.city',
        'governorate' => 'places.governorate',
        'category' => 'places.category',
        'budget_tier' => 'places.budget_tier',
        'status' => 'places.status',
        'safety_status' => 'places.safety_status',
    ];

    public function __construct(private readonly EmbeddingProvider $embeddingProvider) {}

    public function search(string $query, int $limit = 20, array $filters = []): Collection
    {
        $query = trim($query);
        if ($query === '') {
            throw new InvalidArgumentException('Semantic search query cannot be empty.');
        }
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('Semantic search requires PostgreSQL with pgvector.');
        }

        $result = $this->embeddingProvider->embed($query, (string) Str::uuid());
        $vector = EmbeddingVector::fromArray($result['embedding'])->toPgLiteral();
        $limit = max(1, min(100, $limit));

        $builder = DB::table('place_embeddings')
            ->join('places', 'places.id', '=', 'place_embeddings.place_id')
            ->select([
                'place_embeddings.place_id',
                'place_embeddings.model_name',
                'place_embeddings.model_version',
            ])
            ->selectRaw(
                '1 - (place_embeddings.embedding <=> CAST(? AS vector)) AS semantic_similarity',
                [$vector]
            )
            ->where('place_embeddings.status', PlaceEmbedding::STATUS_ACTIVE)
            ->where('place_embeddings.model_name', $this->embeddingProvider->modelName())
            ->where('place_embeddings.model_version', $this->embeddingProvider->modelVersion())
            ->whereNotNull('place_embeddings.embedding')
            ->where('places.status', $filters['status'] ?? 'Approved')
            ->where('places.safety_status', $filters['safety_status'] ?? 'open');

        foreach (self::FILTERS as $key => $column) {
            if (in_array($key, ['status', 'safety_status'], true) || ! isset($filters[$key])) {
                continue;
            }

            $builder->where($column, $filters[$key]);
        }

        return $builder
            ->orderByRaw('place_embeddings.embedding <=> CAST(? AS vector)', [$vector])
            ->limit($limit)
            ->get()
            ->map(function (object $row): object {
                $row->semantic_similarity = (float) $row->semantic_similarity;
                $row->retrieval_method = 'exact_cosine';

                return $row;
            });
    }
}
