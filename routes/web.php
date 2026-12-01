<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MockReceiverController;
use App\Http\Controllers\ReceiveWebhookController;
use App\Http\Middleware\DashboardAuth;
use Illuminate\Support\Facades\Route;

// Public: where senders post webhooks. No CSRF, no auth (use a signing secret instead).
Route::post('/hooks/{endpoint}', ReceiveWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('hooks.receive');

// Public: a flaky receiver to demo retries. /mock/flaky/2 fails twice per event, then succeeds.
Route::post('/mock/flaky/{failTimes?}', MockReceiverController::class)
    ->whereNumber('failTimes')
    ->name('mock.flaky');

// Dashboard.
Route::middleware(DashboardAuth::class)->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/endpoints', [DashboardController::class, 'storeEndpoint'])->name('endpoints.store');
    Route::get('/endpoints/{endpoint}', [DashboardController::class, 'showEndpoint'])->name('endpoints.show');
    Route::post('/endpoints/{endpoint}/test', [DashboardController::class, 'sendTest'])->name('endpoints.test');
    Route::get('/events/{event}', [DashboardController::class, 'showEvent'])->name('events.show');
    Route::post('/events/{event}/replay', [DashboardController::class, 'replay'])->name('events.replay');
});
