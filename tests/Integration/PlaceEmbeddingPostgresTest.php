<?php

namespace Tests\Integration;

use App\Contracts\EmbeddingProvider;
use App\Contracts\PlaceSemanticSearch;
use App\Models\Place;
use App\Models\PlaceEmbedding;
use App\Models\PlaceImage;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class PlaceEmbeddingPostgresTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('This suite requires PostgreSQL.');
        }

        config()->set('ai.embeddings.dimensions', 1024);
    }

    public function test_pgvector_extension_and_vector_column_are_available(): void
    {
        $extension = DB::selectOne(
            "SELECT extversion FROM pg_extension WHERE extname = 'vector'"
        );
        $column = DB::selectOne(
            "SELECT format_type(a.atttypid, a.atttypmod) AS type
             FROM pg_attribute a
             JOIN pg_class c ON c.oid = a.attrelid
             WHERE c.relname = 'place_embeddings' AND a.attname = 'embedding'"
        );

        $this->assertNotNull($extension);
        $this->assertSame('vector(1024)', $column->type);
    }

    public function test_vector_cast_writes_and_reads_1024_finite_values(): void
    {
        $place = Place::factory()->create();
        $vector = array_fill(0, 1024, 0.0);
        $vector[0] = 1.0;

        $embedding = $this->embedding($place, $vector);

        $this->assertCount(1024, $embedding->fresh()->embedding);
        $this->assertSame(1.0, $embedding->fresh()->embedding[0]);
    }

    public function test_place_images_accept_long_external_references(): void
    {
        $place = Place::factory()->create();
        $longReference = 'places/example/photos/'.str_repeat('a', 600);

        $image = PlaceImage::query()->create([
            'place_id' => $place->id,
            'image_url' => $longReference,
            'photo_name' => $longReference,
            'photo_source' => 'google',
        ]);

        $this->assertSame($longReference, $image->fresh()->image_url);
        $this->assertSame($longReference, $image->fresh()->photo_name);
    }

    public function test_vector_cast_rejects_wrong_dimensions(): void
    {
        $place = Place::factory()->create();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('exactly 1024 dimensions');

        $this->embedding($place, [0.1, 0.2]);
    }

    public function test_vector_cast_rejects_non_finite_values(): void
    {
        $place = Place::factory()->create();
        $vector = array_fill(0, 1024, 0.0);
        $vector[100] = INF;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('finite numbers');

        $this->embedding($place, $vector);
    }

    public function test_exact_cosine_search_returns_expected_place_first(): void
    {
        $historical = Place::factory()->create(['name_en' => 'Ancient Citadel']);
        $nature = Place::factory()->create(['name_en' => 'Green Park']);
        $historyVector = array_fill(0, 1024, 0.0);
        $historyVector[0] = 1.0;
        $natureVector = array_fill(0, 1024, 0.0);
        $natureVector[1] = 1.0;
        $this->embedding($historical, $historyVector);
        $this->embedding($nature, $natureVector);

        $provider = new class($historyVector) implements EmbeddingProvider
        {
            public function __construct(private readonly array $vector) {}

            public function embed(string $text, string $requestUuid): array
            {
                return [
                    'embedding' => $this->vector,
                    'dimension' => 1024,
                    'model_name' => $this->modelName(),
                    'model_version' => $this->modelVersion(),
                ];
            }

            public function dimensions(): int
            {
                return 1024;
            }

            public function modelName(): string
            {
                return 'BAAI/bge-m3';
            }

            public function modelVersion(): string
            {
                return 'bge-m3-v1';
            }
        };
        $this->app->instance(EmbeddingProvider::class, $provider);

        $results = $this->app->make(PlaceSemanticSearch::class)
            ->search('أريد زيارة موقع أثري قديم', 10);

        $this->assertSame($historical->id, $results->first()->place_id);
        $this->assertSame('exact_cosine', $results->first()->retrieval_method);
        $this->assertEqualsWithDelta(1.0, $results->first()->semantic_similarity, 0.00001);
    }

    public function test_only_one_active_embedding_is_allowed_per_model_version(): void
    {
        $place = Place::factory()->create();
        $vector = array_fill(0, 1024, 0.0);
        $vector[0] = 1.0;
        $this->embedding($place, $vector, 'first-hash');

        $this->expectException(QueryException::class);

        $this->embedding($place, $vector, 'second-hash');
    }

    /** @param array<int, float> $vector */
    private function embedding(Place $place, array $vector, ?string $hash = null): PlaceEmbedding
    {
        return PlaceEmbedding::query()->create([
            'place_id' => $place->id,
            'model_name' => 'BAAI/bge-m3',
            'model_version' => 'bge-m3-v1',
            'document_version' => 'place_embedding_document_v1',
            'embedding_dimension' => 1024,
            'embedding' => $vector,
            'content_hash' => hash('sha256', $hash ?? (string) $place->id),
            'source_locale' => 'ar-en',
            'status' => PlaceEmbedding::STATUS_ACTIVE,
        ]);
    }
}
