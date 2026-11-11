<?php

use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\SubscriberController;
use App\Http\Controllers\Api\V1\UsageController;
use Illuminate\Support\Facades\Route;

Route::middleware(['public.host', 'throttle:120,1'])->group(function () {
    Route::get('/', fn () => response()->json([
        'name' => 'Mira API',
        'version' => 'v1',
        'docs' => url(page_path('docs')),
    ]));

    Route::get('/health', fn () => response()->json([
        'status' => 'operational',
        'time' => now()->toIso8601String(),
    ]));

    Route::post('/notifications', [NotificationController::class, 'store'])
        ->middleware('api.key:notifications:send');
    Route::get('/notifications/{uuid}', [NotificationController::class, 'show'])
        ->middleware('api.key:notifications:read');

    Route::get('/subscribers', [SubscriberController::class, 'index'])
        ->middleware('api.key:subscribers:read');
    Route::post('/subscribers', [SubscriberController::class, 'store'])
        ->middleware('api.key:subscribers:write');
    Route::delete('/subscribers/{externalId}', [SubscriberController::class, 'destroy'])
        ->middleware('api.key:subscribers:write');

    Route::get('/usage', [UsageController::class, 'show'])
        ->middleware('api.key:usage:read');
});
