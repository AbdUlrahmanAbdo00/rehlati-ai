<?php

namespace App\Services\Plan;

use App\Models\Itinerary;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class PlanService
{
    public function listForUser(User $user): LengthAwarePaginator
    {
        return $user->itineraries()
            ->withCount('items')
            ->orderByDesc('updated_at')
            ->paginate(15);
    }

    public function create(User $user, array $data): Itinerary
    {
        return DB::transaction(function () use ($user, $data) {
            $items = $data['items'] ?? [];
            unset($data['items']);

            $plan = Itinerary::create([
                ...$data,
                'user_id'  => $user->id,
                'language' => $data['language'] ?? 'ar',
                'status'   => $data['status'] ?? 'draft',
                'source'   => $data['source'] ?? 'user',
            ]);

            $this->replaceItems($plan, $items);

            return $plan->load(['items.place']);
        });
    }

    public function show(Itinerary $plan): Itinerary
    {
        return $plan->load(['items.place']);
    }

    public function update(Itinerary $plan, array $data): Itinerary
    {
        return DB::transaction(function () use ($plan, $data) {
            $hasItems = array_key_exists('items', $data);
            $items = $data['items'] ?? [];
            unset($data['items']);

            if (! empty($data)) {
                $plan->update($data);
            }

            if ($hasItems) {
                $this->replaceItems($plan, $items);
            }

            return $plan->fresh()->load(['items.place']);
        });
    }

    public function delete(Itinerary $plan): void
    {
        $plan->delete();
    }

    /**
     * Full replace of plan items.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    public function replaceItems(Itinerary $plan, array $items): void
    {
        $plan->items()->delete();

        foreach ($items as $item) {
            $plan->items()->create([
                'place_id'                  => $item['place_id'],
                'day_number'                => $item['day_number'],
                'visit_order'               => $item['visit_order'],
                'planned_date'              => $item['planned_date'] ?? null,
                'start_time'                => $item['start_time'] ?? null,
                'end_time'                  => $item['end_time'] ?? null,
                'estimated_visit_minutes'   => $item['estimated_visit_minutes'] ?? null,
                'estimated_arrival'         => $item['estimated_arrival'] ?? null,
                'transit_minutes_from_prev' => $item['transit_minutes_from_prev'] ?? null,
                'notes'                     => $item['notes'] ?? null,
                'is_locked'                 => $item['is_locked'] ?? false,
                'metadata'                  => $item['metadata'] ?? null,
            ]);
        }
    }
}
