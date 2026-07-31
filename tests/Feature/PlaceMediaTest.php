<?php

namespace Tests\Feature;

use App\Jobs\UploadPlaceMediaToCloudinary;
use App\Models\Place;
use App\Models\PlaceMedia;
use App\Services\Media\CloudinaryVideoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PlaceMediaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.cloudinary', [
            'cloud_name' => 'demo',
            'api_key' => 'test-api-key',
            'api_secret' => 'test-api-secret',
            'upload_preset' => null,
            'folder' => 'rehlati/place-media',
            'timeout' => 90,
        ]);
    }

    public function test_unauthenticated_cannot_queue_place_media_upload(): void
    {
        $place = Place::factory()->create();

        $this->postJson("/api/admin/places/{$place->id}/media", [
            'source_url' => 'https://example.com/video.mp4',
        ])->assertUnauthorized();
    }

    public function test_admin_can_queue_remote_video_upload(): void
    {
        Queue::fake();

        $place = Place::factory()->create();

        $response = $this->postJson(
            "/api/admin/places/{$place->id}/media",
            [
                'source_url' => 'https://example.com/videos/old-city.mp4',
                'caption' => 'Sunset over the old city',
                'is_primary' => true,
                'sort_order' => 1,
            ],
            $this->adminJwtHeaders()
        );

        $response->assertAccepted()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.media_type', 'video')
            ->assertJsonPath('data.provider', 'cloudinary');

        $mediaId = PlaceMedia::query()->value('id');

        $this->assertDatabaseHas('place_media', [
            'place_id' => $place->id,
            'source_url' => 'https://example.com/videos/old-city.mp4',
            'status' => 'pending',
            'is_primary' => true,
        ]);

        Queue::assertPushed(UploadPlaceMediaToCloudinary::class, function (UploadPlaceMediaToCloudinary $job) use ($mediaId): bool {
            return $job->placeMediaId === (int) $mediaId;
        });
    }

    public function test_upload_job_persists_cloudinary_result(): void
    {
        Http::fake([
            'api.cloudinary.com/v1_1/*/video/upload' => Http::response([
                'public_id' => 'rehlati/place-media/1234567890',
                'secure_url' => 'https://res.cloudinary.com/demo/video/upload/v1234567890/rehlati/place-media/1234567890.mp4',
                'duration' => 44.25,
                'bytes' => 5242880,
                'version' => 1234567890,
                'format' => 'mp4',
            ], 200),
        ]);

        $place = Place::factory()->create();
        $media = PlaceMedia::create([
            'place_id' => $place->id,
            'media_type' => 'video',
            'provider' => 'cloudinary',
            'source_url' => 'https://example.com/videos/old-city.mp4',
            'caption' => 'Sunset over the old city',
            'status' => PlaceMedia::STATUS_PENDING,
            'is_primary' => true,
            'sort_order' => 1,
        ]);

        (new UploadPlaceMediaToCloudinary($media->id))->handle(app(CloudinaryVideoService::class));

        $media->refresh();

        $this->assertSame(PlaceMedia::STATUS_READY, $media->status);
        $this->assertSame('rehlati/place-media/1234567890', $media->cloudinary_public_id);
        $this->assertSame('https://res.cloudinary.com/demo/video/upload/v1234567890/rehlati/place-media/1234567890.mp4', $media->cloudinary_secure_url);
        $this->assertSame(44.25, $media->duration_seconds);
        $this->assertSame(5242880, $media->bytes);
        $this->assertNotNull($media->thumbnail_url);
    }

    public function test_place_detail_includes_media_links(): void
    {
        Http::fake([
            'api.cloudinary.com/v1_1/*/video/upload' => Http::response([
                'public_id' => 'rehlati/place-media/987654321',
                'secure_url' => 'https://res.cloudinary.com/demo/video/upload/v987654321/rehlati/place-media/987654321.mp4',
                'duration' => 15.0,
                'bytes' => 1000,
                'version' => 987654321,
                'format' => 'mp4',
            ], 200),
        ]);

        $place = Place::factory()->create();
        $media = PlaceMedia::create([
            'place_id' => $place->id,
            'media_type' => 'video',
            'provider' => 'cloudinary',
            'source_url' => 'https://example.com/videos/scene.mp4',
            'status' => PlaceMedia::STATUS_PENDING,
        ]);

        (new UploadPlaceMediaToCloudinary($media->id))->handle(app(CloudinaryVideoService::class));

        $response = $this->getJson("/api/places/{$place->id}");

        $response->assertOk()
            ->assertJsonPath('data.media.0.cloudinary_secure_url', 'https://res.cloudinary.com/demo/video/upload/v987654321/rehlati/place-media/987654321.mp4');
    }

    public function test_public_media_endpoint_returns_only_ready_videos(): void
    {
        $place = Place::factory()->create();

        PlaceMedia::create([
            'place_id' => $place->id,
            'media_type' => 'video',
            'provider' => 'cloudinary',
            'source_url' => 'https://example.com/videos/ready.mp4',
            'cloudinary_public_id' => 'ready-public-id',
            'cloudinary_secure_url' => 'https://res.cloudinary.com/demo/video/upload/v1/ready.mp4',
            'status' => PlaceMedia::STATUS_READY,
            'is_primary' => true,
            'sort_order' => 1,
        ]);

        PlaceMedia::create([
            'place_id' => $place->id,
            'media_type' => 'video',
            'provider' => 'cloudinary',
            'source_url' => 'https://example.com/videos/pending.mp4',
            'status' => PlaceMedia::STATUS_PENDING,
            'is_primary' => false,
            'sort_order' => 2,
        ]);

        $response = $this->getJson("/api/places/{$place->id}/media");

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.cloudinary_public_id', 'ready-public-id');
    }

    public function test_admin_can_mark_a_media_item_as_primary(): void
    {
        $place = Place::factory()->create();
        $first = PlaceMedia::create([
            'place_id' => $place->id,
            'media_type' => 'video',
            'provider' => 'cloudinary',
            'source_url' => 'https://example.com/videos/one.mp4',
            'cloudinary_public_id' => 'one-id',
            'cloudinary_secure_url' => 'https://res.cloudinary.com/demo/video/upload/v1/one.mp4',
            'status' => PlaceMedia::STATUS_READY,
            'is_primary' => true,
            'sort_order' => 1,
        ]);

        $second = PlaceMedia::create([
            'place_id' => $place->id,
            'media_type' => 'video',
            'provider' => 'cloudinary',
            'source_url' => 'https://example.com/videos/two.mp4',
            'cloudinary_public_id' => 'two-id',
            'cloudinary_secure_url' => 'https://res.cloudinary.com/demo/video/upload/v1/two.mp4',
            'status' => PlaceMedia::STATUS_READY,
            'is_primary' => false,
            'sort_order' => 2,
        ]);

        $response = $this->patchJson(
            "/api/admin/places/{$place->id}/media/{$second->id}/primary",
            [],
            $this->adminJwtHeaders()
        );

        $response->assertOk()
            ->assertJsonPath('data.id', $second->id)
            ->assertJsonPath('data.is_primary', true);

        $this->assertDatabaseHas('place_media', [
            'id' => $second->id,
            'is_primary' => true,
        ]);
        $this->assertDatabaseHas('place_media', [
            'id' => $first->id,
            'is_primary' => false,
        ]);
    }

    public function test_admin_can_delete_media_and_cloudinary_asset(): void
    {
        Http::fake([
            'api.cloudinary.com/v1_1/*/video/destroy' => Http::response([
                'result' => 'ok',
            ], 200),
        ]);

        $place = Place::factory()->create();
        $media = PlaceMedia::create([
            'place_id' => $place->id,
            'media_type' => 'video',
            'provider' => 'cloudinary',
            'source_url' => 'https://example.com/videos/to-delete.mp4',
            'cloudinary_public_id' => 'delete-me',
            'cloudinary_secure_url' => 'https://res.cloudinary.com/demo/video/upload/v1/to-delete.mp4',
            'status' => PlaceMedia::STATUS_READY,
            'is_primary' => false,
        ]);

        $response = $this->deleteJson(
            "/api/admin/places/{$place->id}/media/{$media->id}",
            [],
            $this->adminJwtHeaders()
        );

        $response->assertOk()
            ->assertJsonPath('message', 'Media deleted successfully.');

        $this->assertDatabaseMissing('place_media', ['id' => $media->id]);
    }
}
