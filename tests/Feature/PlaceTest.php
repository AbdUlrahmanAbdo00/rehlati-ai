<?php

namespace Tests\Feature;

use App\Models\Place;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PlaceTest extends TestCase
{
    use RefreshDatabase;

    // ── GET /api/places ───────────────────────────────────────────────────────

    public function test_index_returns_approved_places(): void
    {
        Place::factory()->count(3)->create();
        Place::factory()->pending()->create();

        $response = $this->getJson('/api/places');

        $response->assertOk()
            ->assertJsonStructure(['data', 'meta'])
            ->assertJsonCount(3, 'data');
    }

    public function test_index_filters_by_governorate(): void
    {
        Place::factory()->inGovernorate('Damascus')->count(2)->create();
        Place::factory()->inGovernorate('Aleppo')->count(3)->create();

        $response = $this->getJson('/api/places?governorate=Damascus');

        $response->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_index_filters_by_category(): void
    {
        Place::factory()->ofCategory('Historical')->count(2)->create();
        Place::factory()->ofCategory('Nature')->count(4)->create();

        $this->getJson('/api/places?category=Historical')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_index_filters_by_budget_tier(): void
    {
        Place::factory()->withBudget('free')->count(2)->create();
        Place::factory()->withBudget('high')->count(3)->create();

        $this->getJson('/api/places?budget_tier=free')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_index_excludes_pending_places(): void
    {
        Place::factory()->pending()->count(5)->create();

        $this->getJson('/api/places')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_index_is_paginated(): void
    {
        Place::factory()->count(20)->create();

        $response = $this->getJson('/api/places?per_page=5');

        $response->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.per_page', 5)
            ->assertJsonPath('meta.total', 20);
    }

    // ── GET /api/places/{id} ──────────────────────────────────────────────────

    public function test_show_returns_place_detail(): void
    {
        $place = Place::factory()->create(['name_ar' => 'متحف إدلب']);

        $response = $this->getJson("/api/places/{$place->id}");

        $response->assertOk()
            ->assertJsonPath('data.name_ar', 'متحف إدلب')
            ->assertJsonStructure(['data' => ['id', 'name_ar', 'governorate', 'category', 'budget_tier']]);
    }

    public function test_show_returns_404_for_pending_place(): void
    {
        $place = Place::factory()->pending()->create();

        $this->getJson("/api/places/{$place->id}")
            ->assertNotFound();
    }

    public function test_show_returns_404_for_nonexistent_place(): void
    {
        $this->getJson('/api/places/99999')
            ->assertNotFound();
    }

    // ── GET /api/places/search ────────────────────────────────────────────────

    public function test_search_finds_place_by_arabic_name(): void
    {
        Place::factory()->create(['name_ar' => 'متحف إدلب الوطني']);
        Place::factory()->create(['name_ar' => 'حديقة الزهور']);

        $this->getJson('/api/places/search?q=متحف')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_search_finds_place_by_governorate(): void
    {
        Place::factory()->inGovernorate('Damascus')->count(2)->create();
        Place::factory()->inGovernorate('Aleppo')->create();

        $this->getJson('/api/places/search?q=Damascus')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_search_requires_minimum_two_characters(): void
    {
        $this->getJson('/api/places/search?q=م')
            ->assertUnprocessable();
    }

    public function test_search_requires_q_parameter(): void
    {
        $this->getJson('/api/places/search')
            ->assertUnprocessable();
    }

    public function test_search_excludes_pending_places(): void
    {
        Place::factory()->pending()->create(['name_ar' => 'مكان مخفي']);

        $this->getJson('/api/places/search?q=مكان')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    // ── POST /api/places ──────────────────────────────────────────────────────

    public function test_store_requires_authentication(): void
    {
        $this->postJson('/api/places', [])->assertUnauthorized();
    }

    public function test_store_creates_pending_place(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $response = $this->postJson('/api/places', [
            'name_ar'     => 'مكان جديد رائع',
            'governorate' => 'Idlib',
            'city'        => 'Idlib City',
            'latitude'    => 35.93,
            'longitude'   => 36.63,
            'category'    => 'Historical',
        ], $this->jwtHeaders($user));

        $response->assertCreated()
            ->assertJsonPath('data.name_ar', 'مكان جديد رائع');

        $this->assertDatabaseHas('places', [
            'name_ar' => 'مكان جديد رائع',
            'status'  => 'Pending',
        ]);
    }

    public function test_store_validates_required_fields(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/places', [
            'name_ar' => 'مكان بدون إحداثيات',
        ], $this->jwtHeaders($user))->assertUnprocessable();
    }

    public function test_store_validates_category_enum(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/places', [
            'name_ar'     => 'مكان',
            'governorate' => 'Idlib',
            'city'        => 'Idlib',
            'latitude'    => 35.93,
            'longitude'   => 36.63,
            'category'    => 'InvalidCategory',
        ], $this->jwtHeaders($user))->assertUnprocessable();
    }

    public function test_store_with_image_upload(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $response = $this->postJson('/api/places', [
            'name_ar'     => 'مكان مع صورة',
            'governorate' => 'Homs',
            'city'        => 'Homs City',
            'latitude'    => 34.73,
            'longitude'   => 36.72,
            'category'    => 'Nature',
            'images'      => [UploadedFile::fake()->create('place.jpg', 100, 'image/jpeg')],
        ], $this->jwtHeaders($user));

        $response->assertCreated();

        $this->assertDatabaseHas('place_images', [
            'place_id'     => $response->json('data.id'),
            'is_main_image'=> true,
            'photo_source' => 'user_upload',
        ]);
    }
}
