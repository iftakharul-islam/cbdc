<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Database Schema Designer - SPA routes
| All routes are handled by React Router
|
*/

// Serve the SPA for all routes
Route::get('/{any?}', function () {
    return view('welcome');
})->where('any', '.*');
