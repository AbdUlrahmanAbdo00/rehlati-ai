<?php

use App\Http\Controllers\API\Admin\AdminPlaceController;
use App\Http\Controllers\API\AuthController;
use App\Http\Controllers\API\GovernorateController;
use App\Http\Controllers\API\PlaceController;
use App\Http\Controllers\API\RecommendationController;
use App\Http\Controllers\API\UserPreferenceController;
use Illuminate\Support\Facades\Route;

// ── Authentication ─────────────────────────────────────────────────────────
Route::prefix('auth')->group(function (): void {
    Route::post('register-or-signin', [AuthController::class, 'registerOrSignIn']);
    Route::post('verify-otp',         [AuthController::class, 'verifyOTP']);
    Route::get('me',                  [AuthController::class, 'me'])->middleware('auth:api');
});

// ── Public ─────────────────────────────────────────────────────────────────
Route::get('governorates',   [GovernorateController::class, 'index']);
Route::get('places/search',  [PlaceController::class, 'search']);
Route::get('places/{id}',    [PlaceController::class, 'show'])->whereNumber('id');
Route::get('places',         [PlaceController::class, 'index']);

// ── Recommendations (public + enriched when authenticated) ─────────────────
Route::get('recommendations', [RecommendationController::class, 'index']);

// ── Authenticated user ─────────────────────────────────────────────────────
Route::middleware('auth:api')->group(function (): void {
    Route::post('places', [PlaceController::class, 'store']);

    Route::prefix('preferences')->group(function (): void {
        Route::get('/',  [UserPreferenceController::class, 'show']);
        Route::post('/', [UserPreferenceController::class, 'upsert']);
    });
});

// ── Admin ──────────────────────────────────────────────────────────────────
Route::prefix('admin')
    ->middleware(['auth:api', 'isAdmin'])
    ->group(function (): void {
        Route::post('places',                    [AdminPlaceController::class, 'store']);
        Route::get('places/pending',             [AdminPlaceController::class, 'pendingPlaces']);
        Route::patch('places/{id}/approve',      [AdminPlaceController::class, 'approve'])->whereNumber('id');
        Route::patch('places/{id}',              [AdminPlaceController::class, 'update'])->whereNumber('id');
    });
