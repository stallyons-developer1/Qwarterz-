<?php

use App\Http\Controllers\BillingController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\PlayController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SoloGameController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');
Route::view('/solo', 'solo')->name('solo');

Route::get('/play/{level}', PlayController::class)->name('play');

// Plans + billing (Stripe via Cashier) — Qwarterz.com only
Route::middleware('paid-edition')->group(function () {
    Route::get('/plans', [BillingController::class, 'plans'])->name('plans');

    Route::middleware('auth')->group(function () {
        Route::post('/billing/checkout/{plan}', [BillingController::class, 'checkout'])
            ->middleware('verified')
            ->name('billing.checkout');
        Route::get('/billing', [BillingController::class, 'show'])->name('billing');
        Route::get('/billing/portal', [BillingController::class, 'portal'])->name('billing.portal');
    });
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', ProfileController::class)->name('profile');
    Route::get('/history', HistoryController::class)->name('history');
    Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');

    Route::post('/solo-games/{soloGame}/finish', [SoloGameController::class, 'finish'])
        ->middleware('throttle:30,1')
        ->name('solo-games.finish');
    Route::post('/solo-games/{soloGame}/abandon', [SoloGameController::class, 'abandon'])
        ->name('solo-games.abandon');
});
