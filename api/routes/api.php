<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\JobController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\QuoteController;
use App\Http\Controllers\Api\V1\ReferenceDataController;
use App\Http\Controllers\Api\V1\RiderApplicationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes (v1)
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {
    // Reference Data (public/cached)
    Route::get('depots', [ReferenceDataController::class, 'depots']);
    Route::get('options', [ReferenceDataController::class, 'options']);

    // Pricing Quotes (rate-limited)
    Route::post('quotes', [QuoteController::class, 'store'])
        ->middleware('throttle:30,1'); // 30 quotes per minute

    // Guest Auth routes (rate-limited)
    Route::prefix('auth')->group(function () {
        Route::post('google', [AuthController::class, 'google'])
            ->middleware('throttle:10,1'); // 10 attempts per minute
    });

    // Authenticated routes
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);

        Route::get('me', [ProfileController::class, 'show']);
        Route::patch('me', [ProfileController::class, 'update']);

        // Customer Jobs
        Route::get('jobs', [JobController::class, 'index']);
        Route::post('jobs', [JobController::class, 'store']);
        Route::get('jobs/{job}', [JobController::class, 'show']);

        // Rider Application & Profile
        Route::prefix('rider')->group(function () {
            Route::post('apply', [RiderApplicationController::class, 'apply']);
            Route::get('profile', [RiderApplicationController::class, 'profile']);
            Route::patch('availability', [RiderApplicationController::class, 'toggleAvailability']);
        });
    });
});
