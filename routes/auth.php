<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\PasskeyController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Support\Facades\Route;

// Sign-in, registration and passwords move to the Anysio hub when AUTH_DRIVER=hub.
if (\App\Services\Hub\HubMode::enabled()) {
    require __DIR__.'/hubAuth.php';

    return;
}

Route::middleware('guest')->group(function () {
    Route::get('register', [RegisteredUserController::class, 'create'])
        ->name('register');

    Route::post('register', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:5,1');

    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store']);

    Route::post('passkeys/authentication/options', [PasskeyController::class, 'authenticationOptions'])
        ->middleware('throttle:15,1')->block(10, 10)->name('passkeys.authentication.options');
    Route::post('passkeys/authentication', [PasskeyController::class, 'authenticate'])
        ->middleware('throttle:10,1')->block(10, 10)->name('passkeys.authenticate');

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->name('password.store');
});

Route::middleware('auth')->group(function () {
    Route::middleware(['verified', 'throttle:10,1'])->group(function () {
        Route::get('device-sign-in/setup', [PasskeyController::class, 'setup'])->name('passkeys.setup');
        Route::post('device-sign-in/setup/options', [PasskeyController::class, 'setupOptions'])
            ->block(10, 10)->name('passkeys.setup.options');
        Route::post('device-sign-in/setup/skip', [PasskeyController::class, 'skipSetup'])
            ->block(10, 10)->name('passkeys.setup.skip');
        Route::post('passkeys/registration/options', [PasskeyController::class, 'registrationOptions'])
            ->block(10, 10)->name('passkeys.registration.options');
        Route::post('passkeys', [PasskeyController::class, 'store'])->block(10, 10)->name('passkeys.store');
        Route::delete('passkeys/{passkey}', [PasskeyController::class, 'destroy'])->name('passkeys.destroy');
    });
    Route::get('verify-email', EmailVerificationPromptController::class)
        ->name('verification.notice');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);

    Route::put('password', [PasswordController::class, 'update'])->name('password.update');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');

    Route::get('logout', function () {
        return redirect()->route('login');
    });
});
