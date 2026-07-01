<?php

namespace Tests\Feature;

use App\Models\Place;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GovernorateTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_returns_governorates_with_place_counts(): void
    {
        Place::factory()->inGovernorate('Damascus')->count(3)->create();
        Place::factory()->inGovernorate('Aleppo')->count(5)->create();
        Place::factory()->inGovernorate('Homs')->count(1)->create();

        $response = $this->getJson('/api/governorates');

        $response->assertOk()
            ->assertJsonStructure(['data' => [['name', 'places_count']]])
            ->assertJsonCount(3, 'data');
    }

    public function test_index_excludes_governorates_with_no_approved_places(): void
    {
        Place::factory()->inGovernorate('Damascus')->count(2)->create();
        Place::factory()->pending()->inGovernorate('Idlib')->count(3)->create();

        $response = $this->getJson('/api/governorates');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonFragment(['name' => 'Damascus']);
    }

    public function test_index_orders_by_places_count_descending(): void
    {
        Place::factory()->inGovernorate('Homs')->count(1)->create();
        Place::factory()->inGovernorate('Aleppo')->count(5)->create();
        Place::factory()->inGovernorate('Damascus')->count(3)->create();

        $response = $this->getJson('/api/governorates');

        $data = $response->json('data');

        $this->assertEquals('Aleppo',   $data[0]['name']);
        $this->assertEquals('Damascus', $data[1]['name']);
        $this->assertEquals('Homs',     $data[2]['name']);
    }

    public function test_index_returns_empty_when_no_places(): void
    {
        $this->getJson('/api/governorates')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }
}
