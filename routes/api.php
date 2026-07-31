<?php

use App\Http\Controllers\API\Admin\AdminPlaceController;
use App\Http\Controllers\API\AuthController;
use App\Http\Controllers\API\Admin\AdminPlaceMediaController;
use App\Http\Controllers\API\EmbeddingSearchController;
use App\Http\Controllers\API\ChatMessageController;
use App\Http\Controllers\API\ChatSessionController;
use App\Http\Controllers\API\FavoriteController;
use App\Http\Controllers\API\GovernorateController;
use App\Http\Controllers\API\InteractionController;
use App\Http\Controllers\API\PlaceController;
use App\Http\Controllers\API\PlaceRatingController;
use App\Http\Controllers\API\PlanController;
use App\Http\Controllers\API\ProfileController;
use App\Http\Controllers\API\RecommendationController;
use App\Http\Controllers\API\RecommendationImpressionController;
use App\Http\Controllers\API\RecommendationInteractionController;
use App\Http\Controllers\API\UserPreferenceController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function (): void {
    Route::post('login', [AuthController::class, 'login']);
    Route::post('register', [AuthController::class, 'register']);
    Route::post('verify-otp', [AuthController::class, 'verifyOTP']);
    Route::get('me', [AuthController::class, 'me'])->middleware('auth:api');
});

Route::get('governorates', [GovernorateController::class, 'index']);
Route::get('places/search', [PlaceController::class, 'search']);
Route::get('places/{place}/ratings', [PlaceRatingController::class, 'index'])->whereNumber('place');
Route::get('places/{place}/media', [PlaceController::class, 'media'])->whereNumber('place');
Route::get('places/{id}', [PlaceController::class, 'show'])->whereNumber('id');
Route::get('places', [PlaceController::class, 'index']);
Route::get('embeddings/search', [EmbeddingSearchController::class, 'index'])
    ->withoutMiddleware('auth:api');

Route::middleware('auth:api')->group(function (): void {

    Route::post('places', [PlaceController::class, 'store']);
    Route::get('places/{place}/rating', [PlaceRatingController::class, 'showMine'])->whereNumber('place');
    Route::put('places/{place}/rating', [PlaceRatingController::class, 'upsert'])->whereNumber('place');
    Route::delete('places/{place}/rating', [PlaceRatingController::class, 'destroy'])->whereNumber('place');
    Route::post('interactions', [InteractionController::class, 'store']);
    Route::get('recommendations', [RecommendationController::class, 'index']);
    Route::get('recommendations/algorithms', [RecommendationController::class, 'algorithms']);
    Route::get('recommendations/metrics', [RecommendationController::class, 'metrics']);
    Route::post('recommendations/impressions', [RecommendationImpressionController::class, 'store']);
    Route::post('recommendation/interactions', [RecommendationInteractionController::class, 'store']);
    Route::get('recommendation/behavior-profile', [RecommendationInteractionController::class, 'behaviorProfile']);

    Route::prefix('preferences')->group(function (): void {
        Route::get('/', [UserPreferenceController::class, 'show']);
        Route::post('/', [UserPreferenceController::class, 'upsert']);
    });

    // Profile
    Route::get('profile', [ProfileController::class, 'show']);
    Route::put('profile', [ProfileController::class, 'update']);

    // JWT
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::post('auth/refresh', [AuthController::class, 'refresh']);

    // Favorites
    Route::get('favorites', [FavoriteController::class, 'index']);
    Route::post('favorites/{placeId}', [FavoriteController::class, 'store'])->whereNumber('placeId');
    Route::delete('favorites/{placeId}', [FavoriteController::class, 'destroy'])->whereNumber('placeId');

    // Chat Sessions & AI Assistant
    Route::get('chat-sessions', [ChatSessionController::class, 'index']);
    Route::post('chat-sessions', [ChatSessionController::class, 'store']);
    Route::get('chat-sessions/{session}', [ChatSessionController::class, 'show'])->whereNumber('session');
    Route::delete('chat-sessions/{session}', [ChatSessionController::class, 'destroy'])->whereNumber('session');
    Route::get('chat-sessions/{session}/messages', [ChatMessageController::class, 'index'])->whereNumber('session');
    Route::post('chat-sessions/{session}/messages', [ChatMessageController::class, 'store'])->whereNumber('session');

    // Personal travel plans (itineraries) — not tours/bookings
    Route::get('plans', [PlanController::class, 'index']);
    Route::post('plans', [PlanController::class, 'store']);
    Route::get('plans/{plan}', [PlanController::class, 'show'])->whereNumber('plan');
    Route::put('plans/{plan}', [PlanController::class, 'update'])->whereNumber('plan');
    Route::delete('plans/{plan}', [PlanController::class, 'destroy'])->whereNumber('plan');
    Route::post('plans/{plan}/duplicate', [PlanController::class, 'duplicate'])->whereNumber('plan');
    Route::post('plans/{plan}/share', [PlanController::class, 'share'])->whereNumber('plan');
    Route::get('plans/{plan}/export/pdf', [PlanController::class, 'exportPdf'])->whereNumber('plan');
});

Route::prefix('admin')
    ->middleware(['auth:api', 'isAdmin'])
    ->group(function (): void {
        Route::post('places', [AdminPlaceController::class, 'store']);
        Route::get('places/pending', [AdminPlaceController::class, 'pendingPlaces']);
    Route::patch('places/{id}/approve', [AdminPlaceController::class, 'approve'])->whereNumber('id');
    Route::patch('places/{id}', [AdminPlaceController::class, 'update'])->whereNumber('id');
    Route::post('places/{place}/media', [AdminPlaceMediaController::class, 'store'])->whereNumber('place');
    Route::patch('places/{place}/media/{media}/primary', [AdminPlaceMediaController::class, 'makePrimary'])
        ->whereNumber('place')
        ->whereNumber('media');
    Route::delete('places/{place}/media/{media}', [AdminPlaceMediaController::class, 'destroy'])
        ->whereNumber('place')
        ->whereNumber('media');
});
