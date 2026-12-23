<?php

use Illuminate\Support\Facades\Route;

/*
 * The React frontend is built into public/ (`npm run build:laravel` in the project root),
 * so the UI and the REST API (/api/v1) share one origin. Apache serves public/index.html
 * directly; this route covers `php artisan serve` and any server that hits index.php first.
 */
Route::get('/', function () {
    $spa = public_path('index.html');

    if (is_file($spa)) {
        return response()->file($spa, ['Cache-Control' => 'no-cache']);
    }

    return view('welcome');
});
