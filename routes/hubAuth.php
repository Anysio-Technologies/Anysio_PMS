<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Hub\HubInvitationController;
use App\Http\Controllers\Hub\HubLoginController;
use App\Http\Controllers\Hub\HubWebhookController;
use App\Services\Hub\HubMode;
use Illuminate\Support\Facades\Route;

/*
 * Auth routes while the Anysio hub handles accounts (AUTH_DRIVER=hub). Route names match
 * routes/auth.php so existing links keep working; pages that moved send people to the hub.
 */

$toHub = fn (string $path) => fn () => redirect()->away(HubMode::url($path));

Route::get('login', [HubLoginController::class, 'redirect'])->middleware('guest')->name('login');
Route::get('auth/hub/redirect', [HubLoginController::class, 'redirect'])->middleware('guest')->name('hub.redirect');
Route::get('auth/hub/callback', [HubLoginController::class, 'callback'])->middleware('throttle:20,1')->name('hub.callback');
Route::post('hub/webhook', HubWebhookController::class)->middleware('throttle:300,1')->name('hub.webhook');

Route::middleware('guest')->group(function () use ($toHub) {
    // PMS keeps its own sign-up form (its fields differ per product); it creates the Anysio account on the hub.
    Route::get('register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('register', [RegisteredUserController::class, 'store'])->middleware('throttle:10,1');
    Route::get('forgot-password', $toHub('forgot-password'))->name('password.request');
    Route::get('reset-password/{token}', $toHub('forgot-password'))->name('password.reset');
});

Route::middleware('auth')->group(function () use ($toHub) {
    Route::get('verify-email', $toHub('verify-email'))->name('verification.notice');
    Route::get('confirm-password', $toHub('account'))->name('password.confirm');
    Route::get('account/password', $toHub('account'))->name('password.update');
    Route::get('account/passkeys', $toHub('account#passkeys'))->name('passkeys.setup');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::get('logout', fn () => redirect()->route('login'));

    Route::post('tenants/{tenant}/hub-invite', [HubInvitationController::class, 'tenant'])->middleware('throttle:10,1')->name('hub.invite.tenant');
    Route::post('owners/{owner}/hub-invite', [HubInvitationController::class, 'owner'])->middleware('throttle:10,1')->name('hub.invite.owner');
});
