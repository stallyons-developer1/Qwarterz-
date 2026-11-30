<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\BattleController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\LobbyController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\PlayController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RankingController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SoloGameController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');
Route::view('/solo', 'solo')->name('solo');

Route::get('/play/{level}', PlayController::class)->name('play');

// Plans + billing (Stripe via Cashier) — Qwarterz.com only
Route::middleware('paid-edition')->group(function () {
    Route::get('/plans', [BillingController::class, 'plans'])->name('plans');
    Route::get('/rankings', [RankingController::class, 'index'])->name('rankings');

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

// Multiplayer (duels) — needs the Ranked plan on Qwarterz.com, free on Breeze
Route::middleware(['auth', 'feature:multiplayer'])->group(function () {
    Route::get('/multiplayer', [LobbyController::class, 'multiplayer'])->name('multiplayer');
    Route::post('/battles/duel', [BattleController::class, 'challenge'])
        ->middleware('throttle:20,1')
        ->name('battles.challenge');
});

// Group (3–21 players, same board) — needs the Ranked plan on Qwarterz.com, free on Breeze
Route::middleware(['auth', 'feature:group'])->group(function () {
    Route::get('/group', [LobbyController::class, 'group'])->name('group');
    Route::get('/group/rooms', [LobbyController::class, 'rooms'])->name('group.rooms');
    Route::post('/battles/group', [BattleController::class, 'createGroup'])
        ->middleware('throttle:10,1')
        ->name('battles.group');
});

// Battle pages and actions (the player must be in the battle)
Route::middleware('auth')->prefix('battles/{battle}')->name('battles.')->group(function () {
    Route::get('/', [BattleController::class, 'show'])->name('show');
    Route::get('/state', [BattleController::class, 'state'])->name('state');
    Route::post('/accept', [BattleController::class, 'accept'])->name('accept');
    Route::post('/decline', [BattleController::class, 'decline'])->name('decline');
    Route::post('/cancel', [BattleController::class, 'cancel'])->name('cancel');
    Route::post('/join', [BattleController::class, 'join'])->name('join');
    Route::post('/leave', [BattleController::class, 'leave'])->name('leave');
    Route::post('/start', [BattleController::class, 'start'])->name('start');
    Route::post('/progress', [BattleController::class, 'progress'])->middleware('throttle:180,1')->name('progress');
    Route::post('/result', [BattleController::class, 'result'])->middleware('throttle:30,1')->name('result');
    Route::post('/chat', [BattleController::class, 'chat'])->middleware(['feature:messaging', 'throttle:30,1'])->name('chat');
});

// Messages between players
Route::middleware(['auth', 'feature:messaging'])->group(function () {
    Route::get('/messages', [MessageController::class, 'index'])->name('messages.index');
    Route::get('/messages/{user}', [MessageController::class, 'show'])->name('messages.show');
    Route::post('/messages/{user}', [MessageController::class, 'store'])->middleware('throttle:30,1')->name('messages.store');
});

// Admin area (php artisan admin:make email) — hidden from everyone else
Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', Admin\DashboardController::class)->name('dashboard');
    Route::get('/users', [Admin\UserController::class, 'index'])->name('users.index');
    Route::get('/users/{user}', [Admin\UserController::class, 'show'])->name('users.show');
    Route::post('/users/{user}/ban', [Admin\UserController::class, 'ban'])->name('users.ban');
    Route::post('/users/{user}/unban', [Admin\UserController::class, 'unban'])->name('users.unban');
});
