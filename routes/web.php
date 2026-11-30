<?php

use App\Http\Controllers\AdController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\BattleController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\ContestController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\LobbyController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\PlayController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RankingController;
use App\Http\Controllers\ReportController;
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

    // Ads: shown to everyone without the No Ads plan; uploaded by Advertiser-plan players
    Route::get('/ads/slot', [AdController::class, 'slot'])->middleware('throttle:60,1')->name('ads.slot');
    Route::get('/ads/{ad}/click', [AdController::class, 'click'])->whereNumber('ad')->middleware('throttle:60,1')->name('ads.click');
    Route::middleware(['auth', 'verified', 'feature:upload_ads'])->group(function () {
        Route::get('/ads', [AdController::class, 'index'])->name('ads.index');
        Route::post('/ads', [AdController::class, 'store'])->middleware('throttle:10,1')->name('ads.store');
        Route::post('/ads/{ad}/pause', [AdController::class, 'pause'])->name('ads.pause');
        Route::post('/ads/{ad}/resume', [AdController::class, 'resume'])->name('ads.resume');
        Route::delete('/ads/{ad}', [AdController::class, 'destroy'])->name('ads.destroy');
    });

    // Dash Contests: anyone can look; entering and playing needs a verified account
    Route::get('/contests', [ContestController::class, 'index'])->name('contests.index');
    Route::get('/contests/rules', [ContestController::class, 'rules'])->name('contests.rules');
    Route::get('/contests/{contest}', [ContestController::class, 'show'])->whereNumber('contest')->name('contests.show');

    Route::middleware(['auth', 'verified'])->prefix('contests/{contest}')->whereNumber('contest')->name('contests.')->group(function () {
        Route::post('/enter', [ContestController::class, 'enter'])->middleware('throttle:10,1')->name('enter');
        Route::get('/paid', [ContestController::class, 'paid'])->name('paid');
        Route::get('/games/{number}', [ContestController::class, 'play'])->whereNumber('number')->name('play');
        Route::post('/games/{number}/start', [ContestController::class, 'start'])->whereNumber('number')->middleware('throttle:30,1')->name('games.start');
        Route::post('/games/{number}/result', [ContestController::class, 'result'])->whereNumber('number')->middleware('throttle:30,1')->name('games.result');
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

// Report a chat line or direct message to the Qwarterz team
Route::post('/messages/{message}/report', [ReportController::class, 'store'])
    ->middleware(['auth', 'throttle:20,1'])
    ->whereNumber('message')
    ->name('messages.report');

// Admin area (php artisan admin:make email) — hidden from everyone else
Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', Admin\DashboardController::class)->name('dashboard');
    Route::get('/users', [Admin\UserController::class, 'index'])->name('users.index');
    Route::get('/users/{user}', [Admin\UserController::class, 'show'])->name('users.show');
    Route::post('/users/{user}/ban', [Admin\UserController::class, 'ban'])->name('users.ban');
    Route::post('/users/{user}/unban', [Admin\UserController::class, 'unban'])->name('users.unban');

    Route::get('/contests', [Admin\ContestController::class, 'index'])->name('contests.index');
    Route::get('/contests/create', [Admin\ContestController::class, 'create'])->name('contests.create');
    Route::post('/contests', [Admin\ContestController::class, 'store'])->name('contests.store');
    Route::get('/contests/{contest}', [Admin\ContestController::class, 'show'])->whereNumber('contest')->name('contests.show');
    Route::post('/contests/{contest}/cancel', [Admin\ContestController::class, 'cancel'])->whereNumber('contest')->name('contests.cancel');
    Route::post('/contest-entries/{entry}/payout', [Admin\ContestController::class, 'payout'])->name('contests.payout');

    Route::get('/ads', [Admin\AdController::class, 'index'])->name('ads.index');
    Route::post('/ads/{ad}/approve', [Admin\AdController::class, 'approve'])->name('ads.approve');
    Route::post('/ads/{ad}/reject', [Admin\AdController::class, 'reject'])->name('ads.reject');
    Route::post('/ads/{ad}/pause', [Admin\AdController::class, 'pause'])->name('ads.pause');

    Route::get('/reports', [Admin\ReportController::class, 'index'])->name('reports.index');
    Route::post('/reports/{report}/delete-message', [Admin\ReportController::class, 'deleteMessage'])->name('reports.delete-message');
    Route::post('/reports/{report}/ban', [Admin\ReportController::class, 'banSender'])->name('reports.ban');
    Route::post('/reports/{report}/dismiss', [Admin\ReportController::class, 'dismiss'])->name('reports.dismiss');

    Route::get('/content', [Admin\ContentController::class, 'index'])->name('content.index');
    Route::put('/content/lists/{key}', [Admin\ContentController::class, 'updateList'])->name('content.lists.update');
    Route::delete('/content/lists/{key}', [Admin\ContentController::class, 'resetList'])->name('content.lists.reset');
    Route::post('/content/backgrounds', [Admin\ContentController::class, 'storeBackground'])->name('content.backgrounds.store');
    Route::post('/content/backgrounds/{key}/toggle', [Admin\ContentController::class, 'toggleBackground'])->name('content.backgrounds.toggle');
    Route::delete('/content/backgrounds/{key}', [Admin\ContentController::class, 'destroyBackground'])->name('content.backgrounds.destroy');
    Route::post('/content/music', [Admin\ContentController::class, 'storeMusic'])->name('content.music.store');
    Route::delete('/content/music', [Admin\ContentController::class, 'destroyMusic'])->name('content.music.destroy');
});
