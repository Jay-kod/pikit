<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DeviceTokenController;
use App\Http\Controllers\Api\V1\JobController;
use App\Http\Controllers\Api\V1\JobPhotoController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PaystackWebhookController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\QuoteController;
use App\Http\Controllers\Api\V1\ReferenceDataController;
use App\Http\Controllers\Api\V1\RiderApplicationController;
use App\Http\Controllers\Api\V1\RiderJobController;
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

    // Signed photo view URL
    Route::get('job-photos/{photo}', [JobPhotoController::class, 'show'])
        ->name('api.v1.job-photos.show')
        ->middleware('signed');

    // Paystack Webhook (public with signature check)
    Route::post('webhooks/paystack', [PaystackWebhookController::class, 'handle'])
        ->name('api.v1.webhooks.paystack');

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

        // Push Device Tokens
        Route::post('devices', [DeviceTokenController::class, 'store']);
        Route::delete('devices', [DeviceTokenController::class, 'destroy']);

        // Customer Jobs
        Route::get('jobs', [JobController::class, 'index']);
        Route::post('jobs', [JobController::class, 'store']);
        Route::get('jobs/{job}', [JobController::class, 'show']);
        Route::post('jobs/{job}/cancel', [JobController::class, 'cancel']);
        Route::post('jobs/{job}/pay', [PaymentController::class, 'pay']);

        // Rider Application & Profile
        Route::prefix('rider')->group(function () {
            Route::post('apply', [RiderApplicationController::class, 'apply']);
            Route::get('profile', [RiderApplicationController::class, 'profile']);
            Route::patch('availability', [RiderApplicationController::class, 'toggleAvailability']);

            // Rider Assigned Jobs & Lifecycle
            Route::prefix('jobs')->group(function () {
                Route::get('/', [RiderJobController::class, 'index']);
                Route::get('{job}', [RiderJobController::class, 'show']);
                Route::post('{job}/status', [RiderJobController::class, 'updateStatus']);
                Route::post('{job}/photos', [RiderJobController::class, 'uploadPhoto']);
                Route::post('{job}/verify-pin', [RiderJobController::class, 'verifyPin']);
            });
        });
    });
});
