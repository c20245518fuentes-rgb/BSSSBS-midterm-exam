<?php

use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\BillingInvoiceController;
use App\Http\Controllers\CustomerProfileController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\StylistController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('login.store');

    Route::get('register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('register', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('register.store');

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:3,1')
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('password.update');
});

Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function (): void {
    Route::get('/', [AppointmentController::class, 'index']);
    Route::get('profile', [CustomerProfileController::class, 'show'])->name('profile.show');
    Route::put('profile', [CustomerProfileController::class, 'update'])->name('profile.update');
    Route::put('profile/password', [CustomerProfileController::class, 'updatePassword'])->name('profile.password.update');

    Route::resource('services', ServiceController::class)
        ->only(['index']);

    Route::resource('appointments', AppointmentController::class)
        ->only(['index', 'create', 'store']);
    Route::get('appointments/availability', [AppointmentController::class, 'availability'])
        ->name('appointments.availability');
    Route::get('appointments/{appointment}/reschedule', [AppointmentController::class, 'rescheduleForm'])
        ->name('appointments.reschedule');
    Route::patch('appointments/{appointment}/reschedule', [AppointmentController::class, 'reschedule'])
        ->name('appointments.reschedule.update');
    Route::patch('appointments/{appointment}/cancel', [AppointmentController::class, 'cancel'])
        ->name('appointments.cancel');
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::patch('notifications/{notification}/read', [NotificationController::class, 'markAsRead'])
        ->name('notifications.read');
    Route::patch('notifications/read-all', [NotificationController::class, 'markAllAsRead'])
        ->name('notifications.read-all');

    Route::middleware('can:manage-studio')->group(function (): void {
        Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

        Route::resource('services', ServiceController::class)
            ->only(['create', 'store', 'update']);

        Route::resource('stylists', StylistController::class)
            ->only(['index', 'create', 'store', 'edit', 'update']);

        Route::patch('stylists/{stylist}/archive', [StylistController::class, 'archive'])
            ->name('stylists.archive');
        Route::patch('stylists/{stylist}/unarchive', [StylistController::class, 'unarchive'])
            ->name('stylists.unarchive');

        Route::resource('appointments', AppointmentController::class)
            ->only(['update']);

        Route::post('billing-invoices/{invoice}/pay', [BillingInvoiceController::class, 'pay'])
            ->name('billing-invoices.pay');
    });
});
