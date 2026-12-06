<?php

use App\Http\Controllers\Api\PublicBlogController;
use App\Http\Controllers\Api\PublicHeroController;
use Illuminate\Support\Facades\Route;

Route::get('/public/hero', PublicHeroController::class)->middleware('throttle:120,1');

// API baca-saja untuk Astro (build dan SSR). Header: Authorization: Bearer <FRONTEND_API_TOKEN>
Route::middleware('frontend.token')->prefix('public')->group(function () {
    Route::get('/posts', [PublicBlogController::class, 'posts'])->middleware('throttle:600,1');
    Route::get('/redirects', [PublicBlogController::class, 'redirects'])->middleware('throttle:60,1');
});
