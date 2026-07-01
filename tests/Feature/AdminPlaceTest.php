<?php

namespace Tests\Feature;

use App\Models\Place;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminPlaceTest extends TestCase
{
    use RefreshDatabase;

    // ── Access control ────────────────────────────────────────────────────────

    public function test_unauthenticated_cannot_access_admin_routes(): void
    {
        $this->getJson('/api/admin/places/pending')->assertUnauthorized();
    }

    public function test_regular_user_cannot_access_admin_routes(): void
    {
        $user = User::factory()->create(['role' => 'User']);

        $this->getJson('/api/admin/places/pending', $this->jwtHeaders($user))
            ->assertForbidden();
    }

    // ── GET /api/admin/places/pending ─────────────────────────────────────────

    public function test_admin_can_view_pending_places(): void
    {
        Place::factory()->pending()->count(3)->create();
        Place::factory()->count(2)->create(); // Approved — should not appear

        $response = $this->getJson('/api/admin/places/pending', $this->adminJwtHeaders());

        $response->assertOk()
            ->assertJsonCount(3, 'data');
    }

    public function test_pending_list_is_paginated(): void
    {
        Place::factory()->pending()->count(20)->create();

        $response = $this->getJson('/api/admin/places/pending?per_page=5', $this->adminJwtHeaders());

        $response->assertOk()
            ->assertJsonCount(5, 'data');
    }

    // ── PATCH /api/admin/places/{id}/approve ──────────────────────────────────

    public function test_admin_can_approve_pending_place(): void
    {
        $place = Place::factory()->pending()->create();

        $response = $this->patchJson(
            "/api/admin/places/{$place->id}/approve",
            [],
            $this->adminJwtHeaders()
        );

        $response->assertOk();

        $this->assertDatabaseHas('places', [
            'id'     => $place->id,
            'status' => 'Approved',
        ]);
    }

    public function test_approve_returns_404_for_nonexistent_place(): void
    {
        $this->patchJson('/api/admin/places/99999/approve', [], $this->adminJwtHeaders())
            ->assertNotFound();
    }

    // ── PATCH /api/admin/places/{id} ──────────────────────────────────────────

    public function test_admin_can_update_place_name(): void
    {
        $place = Place::factory()->create(['name_ar' => 'الاسم القديم']);

        $response = $this->patchJson(
            "/api/admin/places/{$place->id}",
            ['name_ar' => 'الاسم الجديد'],
            $this->adminJwtHeaders()
        );

        $response->assertOk();
        $this->assertDatabaseHas('places', [
            'id'     => $place->id,
            'name_ar' => 'الاسم الجديد',
        ]);
    }

    public function test_admin_can_delete_specific_images(): void
    {
        Storage::fake('public');
        $place = Place::factory()->create();
        $image = $place->images()->create([
            'image_url'     => Storage::url('places/test.jpg'),
            'is_main_image' => true,
            'photo_source'  => 'admin',
        ]);

        $response = $this->patchJson(
            "/api/admin/places/{$place->id}",
            ['delete_image_ids' => [$image->id]],
            $this->adminJwtHeaders()
        );

        $response->assertOk();
        $this->assertDatabaseMissing('place_images', ['id' => $image->id]);
    }

    public function test_admin_can_upload_new_images(): void
    {
        Storage::fake('public');
        $place = Place::factory()->create();

        $response = $this->patchJson(
            "/api/admin/places/{$place->id}",
            ['images' => [UploadedFile::fake()->create('new.jpg', 100, 'image/jpeg')]],
            $this->adminJwtHeaders()
        );

        $response->assertOk();
        $this->assertDatabaseHas('place_images', ['place_id' => $place->id]);
    }

    public function test_normalise_ensures_exactly_one_main_image(): void
    {
        Storage::fake('public');
        $place = Place::factory()->create();

        // Upload two images — normalise should set exactly one as main
        $this->patchJson(
            "/api/admin/places/{$place->id}",
            [
                'images' => [
                    UploadedFile::fake()->create('a.jpg', 100, 'image/jpeg'),
                    UploadedFile::fake()->create('b.jpg', 100, 'image/jpeg'),
                ],
            ],
            $this->adminJwtHeaders()
        )->assertOk();

        $mainCount = $place->fresh()->images()->where('is_main_image', true)->count();
        $this->assertEquals(1, $mainCount);
    }

    // ── POST /api/admin/places ────────────────────────────────────────────────

    public function test_admin_can_create_approved_place_directly(): void
    {
        Storage::fake('public');

        $response = $this->postJson('/api/admin/places', [
            'name_ar'     => 'مكان إداري جديد',
            'latitude'    => 35.93,
            'longitude'   => 36.63,
            'governorate' => 'Idlib',
            'city'        => 'Idlib City',
            'category'    => 'Historical',
        ], $this->adminJwtHeaders());

        $response->assertCreated();

        $this->assertDatabaseHas('places', [
            'name_ar' => 'مكان إداري جديد',
            'status'  => 'Approved',
        ]);
    }

    public function test_admin_store_validates_required_fields(): void
    {
        $this->postJson('/api/admin/places', [
            'name_ar' => 'بدون إحداثيات',
        ], $this->adminJwtHeaders())->assertUnprocessable();
    }
}
