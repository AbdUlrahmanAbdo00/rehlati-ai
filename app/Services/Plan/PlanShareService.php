<?php

namespace App\Services\Plan;

use App\Models\Itinerary;
use Illuminate\Support\Str;

class PlanShareService
{
    public function share(Itinerary $plan): array
    {
        if (! $plan->share_token) {
            $plan->update([
                'share_token' => Str::random(40),
                'is_public'   => true,
                'shared_at'   => now(),
            ]);
        } elseif (! $plan->is_public) {
            $plan->update([
                'is_public' => true,
                'shared_at' => now(),
            ]);
        }

        $plan->refresh();

        $shareUrl = url('/shared/plans/' . $plan->share_token);

        return [
            'share_token' => $plan->share_token,
            'share_url'   => $shareUrl,
            'is_public'   => $plan->is_public,
            'shared_at'   => $plan->shared_at,
        ];
    }
}
