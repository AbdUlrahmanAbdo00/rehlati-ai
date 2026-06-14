<?php

use App\Http\Controllers\API\AuthController;
use App\Http\Controllers\API\Admin\AdminPlaceController;
use App\Http\Controllers\API\PlaceController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::post('/auth/register-or-signin', [AuthController::class, 'registerOrSignIn']);
Route::post('/auth/verify-otp', [AuthController::class, 'verifyOTP']);

Route::get('/places', [PlaceController::class, 'index']);
Route::post('/places', [PlaceController::class, 'store']);

Route::prefix('admin')
	->middleware(['auth:api', 'isAdmin'])
	->group(function (): void {
		Route::post('/places', [AdminPlaceController::class, 'store']);
		Route::get('/places/pending', [AdminPlaceController::class, 'pendingPlaces']);
		Route::patch('/places/{id}/approve', [AdminPlaceController::class, 'approve']);
		Route::patch('/places/{id}', [AdminPlaceController::class, 'update']);
	});
