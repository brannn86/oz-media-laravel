<?php

use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Support\Facades\Route;

// The settings pages live on the station site now; these keep old links working.
// shortcut: always OZ Bandung's pages; remember the listener's station if more stations get accounts.
Route::redirect('settings', '/oz-bandung/profile');
// GET only: Route::redirect answers every method and would swallow the PATCH and DELETE below.
Route::get('settings/profile', fn () => redirect('/oz-bandung/profile'))->name('profile.edit');
Route::redirect('settings/security', '/oz-bandung/profile/security')->name('security.edit');
Route::redirect('settings/appearance', '/oz-bandung/profile');

// What the station profile page's forms send.
Route::middleware(['auth'])->group(function () {
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
