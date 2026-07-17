<?php

namespace Tests\Feature;

use App\Models\Itinerary;
use App\Models\ItineraryItem;
use App\Models\Place;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PlanTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_create_plan_with_items(): void
    {
        $user = User::factory()->create();
        $place = Place::factory()->create();

        $response = $this->postJson('/api/plans', [
            'title'       => 'يوم في دمشق',
            'governorate' => 'Damascus',
            'city'        => 'Old Damascus',
            'trip_type'   => 'solo',
            'budget_tier' => 'medium',
            'items'       => [
                [
                    'place_id'                => $place->id,
                    'day_number'              => 1,
                    'visit_order'             => 1,
                    'start_time'              => '09:00',
                    'end_time'                => '11:00',
                    'estimated_visit_minutes' => 120,
                    'notes'                   => 'ابدأ مبكراً',
                ],
            ],
        ], $this->jwtHeaders($user));

        $response->assertCreated()
            ->assertJsonPath('data.title', 'يوم في دمشق')
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.source', 'user')
            ->assertJsonPath('data.items.0.place_id', $place->id);

        $this->assertDatabaseHas('itineraries', [
            'user_id' => $user->id,
            'title'   => 'يوم في دمشق',
        ]);
        $this->assertDatabaseCount('itinerary_items', 1);
    }

    public function test_user_can_list_own_plans_only(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        Itinerary::create([
            'user_id'     => $user->id,
            'title'       => 'My Plan',
            'governorate' => 'Damascus',
            'language'    => 'ar',
            'status'      => 'draft',
        ]);

        Itinerary::create([
            'user_id'     => $other->id,
            'title'       => 'Other Plan',
            'governorate' => 'Aleppo',
            'language'    => 'ar',
            'status'      => 'draft',
        ]);

        $this->getJson('/api/plans', $this->jwtHeaders($user))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'My Plan');
    }

    public function test_user_cannot_view_other_users_plan(): void
    {
        $user = User::factory()->create();
        $plan = Itinerary::create([
            'user_id'     => User::factory()->create()->id,
            'title'       => 'Private',
            'governorate' => 'Homs',
            'language'    => 'ar',
            'status'      => 'draft',
        ]);

        $this->getJson("/api/plans/{$plan->id}", $this->jwtHeaders($user))
            ->assertForbidden();
    }

    public function test_update_fully_replaces_items(): void
    {
        $user = User::factory()->create();
        $placeA = Place::factory()->create();
        $placeB = Place::factory()->create();

        $plan = Itinerary::create([
            'user_id'     => $user->id,
            'title'       => 'Plan',
            'governorate' => 'Damascus',
            'language'    => 'ar',
            'status'      => 'draft',
        ]);

        ItineraryItem::create([
            'itinerary_id' => $plan->id,
            'place_id'     => $placeA->id,
            'day_number'   => 1,
            'visit_order'  => 1,
        ]);

        $response = $this->putJson("/api/plans/{$plan->id}", [
            'title' => 'Updated Plan',
            'items' => [
                [
                    'place_id'    => $placeB->id,
                    'day_number'  => 1,
                    'visit_order' => 1,
                ],
                [
                    'place_id'    => $placeA->id,
                    'day_number'  => 1,
                    'visit_order' => 2,
                ],
            ],
        ], $this->jwtHeaders($user));

        $response->assertOk()
            ->assertJsonPath('data.title', 'Updated Plan')
            ->assertJsonCount(2, 'data.items');

        $this->assertDatabaseCount('itinerary_items', 2);
        $this->assertDatabaseHas('itinerary_items', [
            'itinerary_id' => $plan->id,
            'place_id'     => $placeB->id,
            'visit_order'  => 1,
        ]);
    }

    public function test_user_can_duplicate_plan(): void
    {
        $user = User::factory()->create();
        $place = Place::factory()->create();

        $plan = Itinerary::create([
            'user_id'     => $user->id,
            'title'       => 'Original',
            'governorate' => 'Damascus',
            'language'    => 'ar',
            'status'      => 'active',
            'share_token' => 'abc123',
            'is_public'   => true,
        ]);

        ItineraryItem::create([
            'itinerary_id' => $plan->id,
            'place_id'     => $place->id,
            'day_number'   => 1,
            'visit_order'  => 1,
        ]);

        $response = $this->postJson("/api/plans/{$plan->id}/duplicate", [], $this->jwtHeaders($user));

        $response->assertCreated()
            ->assertJsonPath('data.title', 'Copy of Original')
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.is_public', false)
            ->assertJsonPath('data.share_token', null)
            ->assertJsonCount(1, 'data.items');

        $this->assertDatabaseCount('itineraries', 2);
        $this->assertDatabaseCount('itinerary_items', 2);
    }

    public function test_user_can_share_plan_and_get_link(): void
    {
        $user = User::factory()->create();
        $plan = Itinerary::create([
            'user_id'     => $user->id,
            'title'       => 'Share Me',
            'governorate' => 'Damascus',
            'language'    => 'ar',
            'status'      => 'draft',
        ]);

        $response = $this->postJson("/api/plans/{$plan->id}/share", [], $this->jwtHeaders($user));

        $response->assertOk()
            ->assertJsonStructure(['data' => ['share_token', 'share_url', 'is_public', 'shared_at']]);

        $this->assertTrue($response->json('data.is_public'));
        $this->assertNotEmpty($response->json('data.share_token'));
        $this->assertStringContainsString('/shared/plans/', $response->json('data.share_url'));
    }

    public function test_user_can_export_plan_pdf(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $place = Place::factory()->create();
        $plan = Itinerary::create([
            'user_id'     => $user->id,
            'title'       => 'PDF Plan',
            'governorate' => 'Damascus',
            'language'    => 'ar',
            'status'      => 'draft',
        ]);

        ItineraryItem::create([
            'itinerary_id' => $plan->id,
            'place_id'     => $place->id,
            'day_number'   => 1,
            'visit_order'  => 1,
            'notes'        => 'Note',
        ]);

        $response = $this->get("/api/plans/{$plan->id}/export/pdf", $this->jwtHeaders($user));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', $response->headers->get('content-type'));

        $plan->refresh();
        $this->assertNotNull($plan->pdf_path);
        Storage::disk('public')->assertExists($plan->pdf_path);
    }

    public function test_user_can_delete_plan(): void
    {
        $user = User::factory()->create();
        $plan = Itinerary::create([
            'user_id'     => $user->id,
            'title'       => 'Delete Me',
            'governorate' => 'Damascus',
            'language'    => 'ar',
            'status'      => 'draft',
        ]);

        $this->deleteJson("/api/plans/{$plan->id}", [], $this->jwtHeaders($user))
            ->assertOk()
            ->assertJsonPath('message', 'تم حذف الخطة.');

        $this->assertDatabaseMissing('itineraries', ['id' => $plan->id]);
    }
}
