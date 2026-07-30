<?php

namespace Tests\Feature;

use App\Contracts\PlaceSemanticSearch;
use App\Models\Place;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmbeddingSearchTest extends TestCase
{
    use RefreshDatabase;

    private function approvedPlace(array $overrides = []): Place
    {
        return Place::factory()->create(array_merge([
            'status' => 'Approved',
            'safety_status' => 'open',
        ], $overrides));
    }

    public function test_embedding_search_is_publicly_accessible(): void
    {
        $this->approvedPlace();

        $this->getJson('/api/embeddings/search?query=أريد مكان أثري قديم')
            ->assertOk();
    }

    public function test_embedding_search_returns_ranked_places_with_similarity(): void
    {
        $user = User::factory()->create();
        $historical = $this->approvedPlace(['name_en' => 'Ancient Citadel']);
        $nature = $this->approvedPlace(['name_en' => 'Green Park']);

        $fakeSearch = new class($historical->id, $nature->id) implements PlaceSemanticSearch {
            public array $lastCall = [];

            public function __construct(
                private readonly int $historicalId,
                private readonly int $natureId,
            ) {}

            public function search(string $query, int $limit = 20, array $filters = []): \Illuminate\Support\Collection
            {
                $this->lastCall = compact('query', 'limit', 'filters');

                return collect([
                    (object) [
                        'place_id' => $this->historicalId,
                        'semantic_similarity' => 0.97,
                        'retrieval_method' => 'exact_cosine',
                        'model_name' => 'BAAI/bge-m3',
                        'model_version' => 'bge-m3-v1',
                    ],
                    (object) [
                        'place_id' => $this->natureId,
                        'semantic_similarity' => 0.41,
                        'retrieval_method' => 'exact_cosine',
                        'model_name' => 'BAAI/bge-m3',
                        'model_version' => 'bge-m3-v1',
                    ],
                ]);
            }
        };

        $this->app->instance(PlaceSemanticSearch::class, $fakeSearch);

        $response = $this->getJson('/api/embeddings/search?query=أريد مكان أثري قديم&limit=2', $this->jwtHeaders($user));

        $response->assertOk()
            ->assertJsonPath('query', 'أريد مكان أثري قديم')
            ->assertJsonPath('limit', 2)
            ->assertJsonPath('candidate_count', 2)
            ->assertJsonPath('data.0.place.id', $historical->id)
            ->assertJsonPath('data.0.semantic_similarity', 0.97)
            ->assertJsonPath('data.1.place.id', $nature->id);

        $this->assertSame('أريد مكان أثري قديم', $fakeSearch->lastCall['query'] ?? null);
        $this->assertSame(2, $fakeSearch->lastCall['limit'] ?? null);
    }

    public function test_embedding_search_passes_filters(): void
    {
        $user = User::factory()->create();
        $place = $this->approvedPlace(['city' => 'Damascus', 'governorate' => 'Damascus', 'category' => 'Historical', 'budget_tier' => 'medium']);

        $fakeSearch = new class($place->id) implements PlaceSemanticSearch {
            public array $lastCall = [];

            public function __construct(private readonly int $placeId) {}

            public function search(string $query, int $limit = 20, array $filters = []): \Illuminate\Support\Collection
            {
                $this->lastCall = compact('query', 'limit', 'filters');

                return collect([
                    (object) [
                        'place_id' => $this->placeId,
                        'semantic_similarity' => 0.88,
                        'retrieval_method' => 'exact_cosine',
                        'model_name' => 'BAAI/bge-m3',
                        'model_version' => 'bge-m3-v1',
                    ],
                ]);
            }
        };

        $this->app->instance(PlaceSemanticSearch::class, $fakeSearch);

        $this->getJson('/api/embeddings/search?query=موقع أثري&city=Damascus&governorate=Damascus&category=Historical&budget_tier=medium', $this->jwtHeaders($user))
            ->assertOk();

        $this->assertSame([
            'city' => 'Damascus',
            'governorate' => 'Damascus',
            'category' => 'Historical',
            'budget_tier' => 'medium',
        ], $fakeSearch->lastCall['filters'] ?? []);
    }
}
