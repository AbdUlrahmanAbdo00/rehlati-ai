<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\UserInteraction;
use App\Models\Place;

class FavoriteController extends Controller
{
    public function index()
    {
        $places = Place::whereIn(
            'id',
            UserInteraction::where('user_id', auth()->id())
                ->where('action', 'save')
                ->pluck('place_id')
        )
        ->with('images')
        ->get();

        return response()->json([
            'success' => true,
            'data' => $places
        ]);
    }

    public function store($placeId)
    {
        Place::findOrFail($placeId);

        UserInteraction::firstOrCreate([
            'user_id' => auth()->id(),
            'place_id' => $placeId,
            'action' => 'save',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Added to favorites.'
        ]);
    }

    public function destroy($placeId)
    {
        UserInteraction::where('user_id', auth()->id())
            ->where('place_id', $placeId)
            ->where('action', 'save')
            ->delete();

        return response()->json([
            'success' => true,
            'message' => 'Removed from favorites.'
        ]);
    }
}
