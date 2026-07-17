<?php

namespace App\Policies;

use App\Models\Itinerary;
use App\Models\User;

class PlanPolicy
{
    public function view(User $user, Itinerary $plan): bool
    {
        return $plan->user_id === $user->id;
    }

    public function update(User $user, Itinerary $plan): bool
    {
        return $plan->user_id === $user->id;
    }

    public function delete(User $user, Itinerary $plan): bool
    {
        return $plan->user_id === $user->id;
    }
}
