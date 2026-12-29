<?php

use App\Http\Controllers\Auth\AccountInvitationController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationCodeController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    if (config('auth.allow_public_registration')) {
        Route::get('register', [RegisteredUserController::class, 'create'])
            ->name('register');

        Route::post('register', [RegisteredUserController::class, 'store'])
            ->middleware([
                'throttle:account-creation',
                'suspicious_automation',
            ]);

        Route::get('register/pending', [RegisteredUserController::class, 'pending'])
            ->name('register.pending');

        Route::get('register/verify-email', [EmailVerificationCodeController::class, 'show'])
            ->name('register.verify-email');

        Route::post('register/verify-email', [EmailVerificationCodeController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('register.verify-email.store');

        Route::post('register/verify-email/resend', [EmailVerificationCodeController::class, 'resend'])
            ->middleware('throttle:3,1')
            ->name('register.verify-email.resend');

        Route::post('register/verify-email/email', [EmailVerificationCodeController::class, 'changeEmail'])
            ->middleware('throttle:5,1')
            ->name('register.verify-email.change-email');
    }

    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    // Serialized with POST /orders of the same session (Route::block locks by
    // session id): login revokes the guest's order links, so a guest order still
    // being created by that session must commit before the revocation runs.
    Route::post('login', [AuthenticatedSessionController::class, 'store'])
        ->middleware([
            'throttle:login-attempts',
            'suspicious_automation',
        ])
        ->block(lockSeconds: 30, waitSeconds: 30);

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware([
            'throttle:login-attempts',
            'suspicious_automation',
        ])
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:login-attempts')
        ->name('password.store');

    Route::get('invitation/{token}', [AccountInvitationController::class, 'show'])
        ->name('invitation.show');

    Route::post('invitation', [AccountInvitationController::class, 'store'])
        ->middleware('throttle:login-attempts')
        ->name('invitation.store');
});

Route::middleware('auth')->group(function () {
    Route::get('verify-email', EmailVerificationPromptController::class)
        ->name('verification.notice');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware([
            'signed',
            'throttle:6,1',
        ])
        ->name('verification.verify');

    Route::post(
        'email/verification-notification',
        [EmailVerificationNotificationController::class, 'store']
    )
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);

    Route::put('password', [PasswordController::class, 'update'])
        ->name('password.update');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');

    Route::get('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout.get');
});
