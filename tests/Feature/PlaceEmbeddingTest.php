<?php

namespace Tests\Feature;

use App\Jobs\GeneratePlaceEmbedding;
use App\Models\Place;
use App\Models\PlaceEmbedding;
use App\Services\Embeddings\PlaceEmbeddingDocumentBuilder;
use App\Services\Embeddings\PlaceEmbeddingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class PlaceEmbeddingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('ai.service.base_url', 'http://ai.test');
        config()->set('ai.service.key', 'test-service-key');
        config()->set('ai.embeddings.model_name', 'BAAI/bge-m3');
        config()->set('ai.embeddings.model_version', 'bge-m3-v1');
        config()->set('ai.embeddings.dimensions', 3);
    }

    public function test_document_is_bilingual_versioned_and_excludes_dynamic_ranking_features(): void
    {
        $place = Place::factory()->create([
            'name_ar' => 'قلعة حلب',
            'name_en' => 'Aleppo Citadel',
            'description_ar' => 'معلم تاريخي',
            'description_en' => 'Historic landmark',
            'google_rating' => 4.8,
            'google_reviews_count' => 1000,
            'combined_rating' => 4.7,
            'combined_reviews_count' => 1010,
            'popularity_score' => 99,
            'average_budget_syp_min' => 50000,
            'average_budget_syp_max' => 100000,
        ]);
        $place->tags()->create(['tag' => 'walking', 'tag_type' => 'activity']);
        $builder = app(PlaceEmbeddingDocumentBuilder::class);
        $document = $builder->document($place);
        $hash = $builder->contentHash($place);

        $this->assertSame('place_embedding_document_v1', $document['version']);
        $this->assertSame('قلعة حلب', $document['content']['name']['ar']);
        $this->assertSame('Aleppo Citadel', $document['content']['name']['en']);
        $this->assertContains('walking', $document['content']['activities']);
        $this->assertArrayNotHasKey('google_rating', $document['content']);
        $this->assertArrayNotHasKey('popularity_score', $document['content']);
        $this->assertArrayNotHasKey('opening_hours', $document['content']);
        $this->assertArrayNotHasKey('budget_tier', $document['content']);

        $place->update([
            'google_rating' => 3.2,
            'google_reviews_count' => 2000,
            'combined_rating' => 3.3,
            'combined_reviews_count' => 2010,
            'popularity_score' => 10,
            'average_budget_syp_min' => 1,
            'average_budget_syp_max' => 2,
            'budget_tier' => 'free',
        ]);

        $this->assertSame($hash, $builder->contentHash($place->fresh()));
    }

    public function test_unchanged_content_reuses_active_embedding_without_another_ai_call(): void
    {
        $place = Place::factory()->create();
        $this->fakeSuccessfulEmbedding();
        $service = app(PlaceEmbeddingService::class);

        $first = $service->generate($place);
        $second = $service->generate($place->fresh());

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, $first->attempt_count);
        $this->assertSame(PlaceEmbedding::STATUS_ACTIVE, $first->status);
        $this->assertSame(3, $first->embedding_dimension);
        Http::assertSentCount(1);
        $this->assertDatabaseCount('place_embeddings', 1);
    }

    public function test_failed_changed_embedding_preserves_previous_active_version(): void
    {
        $place = Place::factory()->create(['description_en' => 'Original content']);
        $requestCount = 0;
        Http::fake(function (Request $request) use (&$requestCount) {
            $requestCount++;

            return $requestCount === 1
                ? $this->successfulEmbeddingResponse($request, [0.1, 0.2, 0.3])
                : Http::response(['error' => 'model unavailable'], 503);
        });
        $service = app(PlaceEmbeddingService::class);
        $active = $service->generate($place);

        $place->update(['description_en' => 'Changed semantic content']);

        try {
            $service->generate($place->fresh());
            $this->fail('Expected embedding generation to fail.');
        } catch (RuntimeException) {
            // The persisted version states are the behavior under test.
        }

        $this->assertDatabaseHas('place_embeddings', [
            'id' => $active->id,
            'status' => PlaceEmbedding::STATUS_ACTIVE,
        ]);
        $this->assertDatabaseHas('place_embeddings', [
            'place_id' => $place->id,
            'status' => PlaceEmbedding::STATUS_FAILED,
            'attempt_count' => 1,
        ]);
    }

    public function test_successful_retry_supersedes_old_version_and_keeps_history(): void
    {
        $place = Place::factory()->create(['description_en' => 'Version one']);
        $requestCount = 0;
        Http::fake(function (Request $request) use (&$requestCount) {
            $requestCount++;

            return $this->successfulEmbeddingResponse(
                $request,
                $requestCount === 1 ? [0.1, 0.2, 0.3] : [0.4, 0.5, 0.6]
            );
        });
        $service = app(PlaceEmbeddingService::class);
        $old = $service->generate($place);
        $place->update(['description_en' => 'Version two']);

        $new = $service->generate($place->fresh());

        $this->assertNotSame($old->id, $new->id);
        $this->assertSame(PlaceEmbedding::STATUS_SUPERSEDED, $old->fresh()->status);
        $this->assertSame(PlaceEmbedding::STATUS_ACTIVE, $new->status);
        $this->assertSame([0.4, 0.5, 0.6], $new->embedding);
        $this->assertSame(1, PlaceEmbedding::where('status', PlaceEmbedding::STATUS_ACTIVE)->count());
        $this->assertDatabaseCount('place_embeddings', 2);
    }

    public function test_stale_result_cannot_replace_the_active_embedding(): void
    {
        $place = Place::factory()->create(['description_en' => 'Version one']);
        $service = app(PlaceEmbeddingService::class);
        $this->fakeSuccessfulEmbedding([0.1, 0.2, 0.3]);
        $active = $service->generate($place);

        $place->update(['description_en' => 'Version two']);
        Http::fake(function (Request $request) use ($place) {
            $place->update(['description_en' => 'Version three']);

            return $this->successfulEmbeddingResponse($request, [0.4, 0.5, 0.6]);
        });

        $stale = $service->generate($place->fresh());

        $this->assertSame(PlaceEmbedding::STATUS_SUPERSEDED, $stale->status);
        $this->assertSame(PlaceEmbedding::STATUS_ACTIVE, $active->fresh()->status);
        $this->assertSame($active->id, $place->fresh()->activeEmbedding->id);
    }

    public function test_each_model_version_can_have_one_active_embedding(): void
    {
        $place = Place::factory()->create();
        $service = app(PlaceEmbeddingService::class);
        $this->fakeSuccessfulEmbedding();
        $service->generate($place);

        config()->set('ai.embeddings.model_version', 'bge-m3-v2');
        $this->fakeSuccessfulEmbedding();
        $service->generate($place->fresh());

        $this->assertSame(2, PlaceEmbedding::where('status', PlaceEmbedding::STATUS_ACTIVE)->count());
        $this->assertSame(2, PlaceEmbedding::distinct()->count('model_version'));
    }

    public function test_internal_client_sends_service_key_and_same_request_uuid(): void
    {
        $place = Place::factory()->create();
        $this->fakeSuccessfulEmbedding();

        $embedding = app(PlaceEmbeddingService::class)->generate($place);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://ai.test/internal/embeddings/generate'
            && $request->hasHeader('X-Service-Key', 'test-service-key')
            && $request->header('X-Request-UUID')[0] === $embedding->request_uuid
            && $request['request_uuid'] === $embedding->request_uuid
            && $request['contract_version'] === 'embedding_v1'
        );
    }

    public function test_internal_client_rejects_a_different_model_version(): void
    {
        $place = Place::factory()->create();
        Http::fake(function (Request $request) {
            return Http::response([
                'contract_version' => 'embedding_v1',
                'request_uuid' => $request['request_uuid'],
                'model_name' => $request['model_name'],
                'model_version' => 'unexpected-version',
                'dimension' => 3,
                'embedding' => [0.1, 0.2, 0.3],
            ]);
        });

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('invalid embedding_v1 response');

        app(PlaceEmbeddingService::class)->generate($place);
    }

    public function test_sync_command_only_queues_approved_open_places(): void
    {
        Queue::fake();
        $eligible = Place::factory()->create();
        Place::factory()->pending()->create();
        Place::factory()->closed()->create();

        $this->artisan('embeddings:sync-places')->assertSuccessful();

        Queue::assertPushed(GeneratePlaceEmbedding::class, 1);
        Queue::assertPushed(fn (GeneratePlaceEmbedding $job): bool => $job->placeId === $eligible->id);
    }

    public function test_semantic_model_changes_coalesce_into_one_queued_refresh_job(): void
    {
        config()->set('ai.embeddings.auto_refresh', true);
        Queue::fake();

        $place = Place::factory()->create();
        Queue::assertPushed(GeneratePlaceEmbedding::class, 1);

        $place->update(['google_rating' => 4.9]);
        Queue::assertPushed(GeneratePlaceEmbedding::class, 1);

        $place->update(['description_en' => 'Updated semantic description']);
        $place->tags()->create(['tag' => 'photography', 'tag_type' => 'activity']);
        $place->demographics()->create(['family_friendly' => true]);

        Queue::assertPushed(GeneratePlaceEmbedding::class, 1);
    }

    /** @param array<int, float> $vector */
    private function fakeSuccessfulEmbedding(array $vector = [0.1, 0.2, 0.3]): void
    {
        Http::fake(function (Request $request) use ($vector) {
            return $this->successfulEmbeddingResponse($request, $vector);
        });
    }

    /** @param array<int, float> $vector */
    private function successfulEmbeddingResponse(Request $request, array $vector)
    {
        return Http::response([
            'contract_version' => 'embedding_v1',
            'request_uuid' => $request['request_uuid'],
            'model_name' => $request['model_name'],
            'model_version' => $request['model_version'],
            'dimension' => count($vector),
            'embedding' => $vector,
        ]);
    }
}
