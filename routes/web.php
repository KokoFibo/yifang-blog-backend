<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\Ajax;
use App\Http\Controllers\Auth\ForcePasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeveloperDashboardController;
use App\Http\Controllers\DeveloperHeroScheduleController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\TrashController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserManualController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Panel admin Yifang Blog
|--------------------------------------------------------------------------
| Tidak ada rute pendaftaran: akun hanya dibuat dari menu Pengguna.
*/

// Gambar lama blog (/images/blogs/...) tinggal di situs publik; pratinjau editor mengalihkan ke sana.
Route::get('/images/{path}', fn (string $path) => redirect()->away(config('yifang.frontend.url').'/images/'.$path))
    ->where('path', '.*');

// Satu switcher bahasa global; pilihan disimpan di session.
Route::post('/locale', LocaleController::class)->name('locale.update');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');

    Route::get('/forgot-password', [PasswordResetController::class, 'forgot'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->name('password.update');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/password/change', [ForcePasswordController::class, 'edit'])->name('password.change');
    Route::put('/password/change', [ForcePasswordController::class, 'update'])->name('password.change.update');

    Route::middleware('password.fresh')->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('/manual', UserManualController::class)->name('manual.index');

        // Profil
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

        // Artikel
        Route::get('/posts', [PostController::class, 'index'])->name('posts.index');
        Route::get('/posts/create', [PostController::class, 'create'])->middleware('perm:posts.create')->name('posts.create');
        Route::post('/posts', [PostController::class, 'store'])->middleware('perm:posts.create')->name('posts.store');
        Route::get('/posts/{post}/edit', [PostController::class, 'edit'])->whereNumber('post')->name('posts.edit');
        Route::put('/posts/{post}', [PostController::class, 'update'])->whereNumber('post')->name('posts.update');
        Route::delete('/posts/{post}', [PostController::class, 'destroy'])->whereNumber('post')->middleware('perm:posts.delete')->name('posts.destroy');

        // Kategori
        Route::middleware('perm:categories.manage')->group(function () {
            Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
            Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
            Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
            Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');
        });

        // Media
        Route::middleware('perm:media.upload,media.manage')->group(function () {
            Route::get('/media', [MediaController::class, 'index'])->name('media.index');
            Route::put('/media/{media}', [MediaController::class, 'update'])->name('media.update');
        });
        Route::delete('/media/{media}', [MediaController::class, 'destroy'])->middleware('perm:media.manage')->name('media.destroy');

        // Trash artikel dan gambar
        Route::middleware('perm:posts.delete,media.manage')->group(function () {
            Route::get('/trash', [TrashController::class, 'index'])->name('trash.index');
        });
        Route::put('/trash/posts/{post}/restore', [TrashController::class, 'restorePost'])
            ->whereNumber('post')->middleware('perm:posts.delete')->name('trash.posts.restore');
        Route::delete('/trash/posts/{post}', [TrashController::class, 'destroyPost'])
            ->whereNumber('post')->middleware('perm:posts.delete')->name('trash.posts.destroy');
        Route::put('/trash/media/{media}/restore', [TrashController::class, 'restoreMedia'])
            ->whereNumber('media')->middleware('perm:media.manage')->name('trash.media.restore');
        Route::delete('/trash/media/{media}', [TrashController::class, 'destroyMedia'])
            ->whereNumber('media')->middleware('perm:media.manage')->name('trash.media.destroy');

        // Pengguna, peran, aktivitas
        Route::middleware('perm:users.manage')->group(function () {
            Route::get('/users', [UserController::class, 'index'])->name('users.index');
            Route::post('/users', [UserController::class, 'store'])->name('users.store');
            Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
            Route::put('/users/{user}/password', [UserController::class, 'resetPassword'])->name('users.password');
            Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
        });
        Route::middleware('perm:roles.manage')->group(function () {
            Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
            Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
            Route::put('/roles/{role}', [RoleController::class, 'update'])->name('roles.update');
            Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');
        });

        Route::get('/developer', DeveloperDashboardController::class)
            ->middleware('developer')
            ->name('developer.index');
        Route::middleware('developer')->prefix('developer/hero')->name('developer.hero.')->group(function () {
            Route::post('/', [DeveloperHeroScheduleController::class, 'store'])->name('store');
            Route::put('/{heroSchedule}', [DeveloperHeroScheduleController::class, 'update'])->name('update');
            Route::delete('/{heroSchedule}', [DeveloperHeroScheduleController::class, 'destroy'])->name('destroy');
        });

        // Impor Blog: khusus Developer
        Route::middleware('developer')->prefix('import')->name('import.')->group(function () {
            Route::get('/', [ImportController::class, 'index'])->name('index');
            Route::post('/begin', [ImportController::class, 'begin'])->name('begin');
            Route::post('/{run}/zip', [ImportController::class, 'addZip'])->whereUuid('run')->name('zip');
            Route::post('/{run}/files', [ImportController::class, 'addFiles'])->whereUuid('run')->name('files');
            Route::post('/{run}/scan', [ImportController::class, 'scan'])->whereUuid('run')->name('scan');
            Route::post('/{run}/start', [ImportController::class, 'start'])->whereUuid('run')->name('start');
            Route::get('/{run}/status', [ImportController::class, 'status'])->whereUuid('run')->name('status');
        });

        Route::get('/activity', [ActivityController::class, 'index'])->middleware('perm:audit.view')->name('activity.index');

        // Endpoint JSON untuk widget (dialog media, AI, status build)
        Route::prefix('ajax')->name('ajax.')->group(function () {
            Route::get('/media', [Ajax\MediaController::class, 'index'])->middleware('perm:posts.create,posts.edit_own,posts.edit_all,media.upload,media.manage')->name('media.index');
            Route::post('/media', [Ajax\MediaController::class, 'store'])->middleware('perm:media.upload,media.manage')->name('media.store');
            Route::post('/categories', [Ajax\CategoryController::class, 'store'])->middleware('perm:categories.manage,posts.create')->name('categories.store');
            Route::get('/posts/slug', [Ajax\PostController::class, 'slug'])->middleware('perm:posts.create,posts.edit_own,posts.edit_all')->name('posts.slug');
            Route::post('/ai/translate', [Ajax\AiController::class, 'translate'])->middleware('perm:ai.use')->name('ai.translate');
            Route::post('/ai/description', [Ajax\AiController::class, 'description'])->middleware('perm:ai.use')->name('ai.description');
            Route::post('/ai/category', [Ajax\AiController::class, 'category'])
                ->middleware(['perm:ai.use', 'perm:categories.manage,posts.create'])
                ->name('ai.category');
            Route::get('/build', [Ajax\BuildController::class, 'status'])->name('build.status');
            Route::post('/build', [Ajax\BuildController::class, 'trigger'])->middleware('perm:site.rebuild')->name('build.trigger');
        });
    });
});
