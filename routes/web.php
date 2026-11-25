<?php

use App\Http\Controllers\PlayController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');
Route::view('/solo', 'solo')->name('solo');

Route::get('/play/{level}', PlayController::class)->name('play');
