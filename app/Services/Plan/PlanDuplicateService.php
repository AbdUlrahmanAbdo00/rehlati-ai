<?php

namespace App\Services\Plan;

use App\Models\Itinerary;
use Illuminate\Support\Facades\DB;

class PlanDuplicateService
{
    public function duplicate(Itinerary $plan): Itinerary
    {
        return DB::transaction(function () use ($plan) {
            $plan->load('items');

            $copy = $plan->replicate([
                'share_token',
                'is_public',
                'shared_at',
                'pdf_path',
                'was_selected',
            ]);

            $copy->title = 'Copy of ' . $plan->title;
            $copy->status = 'draft';
            $copy->source = $plan->source ?? 'user';
            $copy->share_token = null;
            $copy->is_public = false;
            $copy->shared_at = null;
            $copy->pdf_path = null;
            $copy->was_selected = false;
            $copy->save();

            foreach ($plan->items as $item) {
                $newItem = $item->replicate();
                $newItem->itinerary_id = $copy->id;
                $newItem->save();
            }

            return $copy->load(['items.place']);
        });
    }
}
