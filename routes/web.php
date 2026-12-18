<?php

use App\Http\Controllers\Auth\SessionController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [SessionController::class, 'store'])->middleware('guest');
Route::post('/logout', [SessionController::class, 'destroy'])->middleware('auth');

// The PWA service worker and manifest are built into public/build but must be
// served from the site root, so the worker's scope covers every page.
Route::get('/{file}', function (string $file) {
    $path = public_path('build/'.$file);

    abort_unless(is_file($path), 404);

    return response()->file($path, [
        'Content-Type' => $file === 'sw.js' ? 'application/javascript' : 'application/manifest+json',
        'Cache-Control' => 'no-cache',
    ]);
})->whereIn('file', ['sw.js', 'manifest.webmanifest']);

// Every other page is handled by the Vue app.
Route::view('/{any?}', 'app')->where('any', '^(?!api/|build/|sanctum/|horizon(/|$)|up$).*$');
