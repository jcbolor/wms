<?php

use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\SessionController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [SessionController::class, 'store'])->middleware('guest');
Route::post('/logout', [SessionController::class, 'destroy'])->middleware('auth');

Route::middleware(['guest', 'throttle:6,1'])->group(function () {
    Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])->name('password.email');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->name('password.update');
});

// The PWA manifest is built into public/build but is linked from the site root.
// (The service worker, public/sw.js, is a plain file: `npm run build` copies it there.)
Route::get('/{file}', function (string $file) {
    $path = public_path('build/'.$file);

    abort_unless(is_file($path), 404);

    return response()->file($path, [
        'Content-Type' => 'application/manifest+json',
        'Cache-Control' => 'no-cache',
    ]);
})->whereIn('file', ['manifest.webmanifest']);

// Every other page is handled by the Vue app.
Route::view('/{any?}', 'app')->where('any', '^(?!api/|build/|sanctum/|horizon(/|$)|up$).*$');
