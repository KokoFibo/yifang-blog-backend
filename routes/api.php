<?php

use App\Http\Controllers\Api\PublicBlogController;
use Illuminate\Support\Facades\Route;

// API baca-saja untuk build Astro. Header: Authorization: Bearer <FRONTEND_API_TOKEN>
Route::middleware(['frontend.token', 'throttle:60,1'])->prefix('public')->group(function () {
    Route::get('/posts', [PublicBlogController::class, 'posts']);
    Route::get('/redirects', [PublicBlogController::class, 'redirects']);
});
