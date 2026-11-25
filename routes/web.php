<?php

use App\Http\Controllers\PlayController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');

Route::get('/play/{level}', PlayController::class)->name('play');
