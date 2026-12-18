<?php

use App\Http\Controllers\Admin\AlertController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DeviceController;
use App\Http\Controllers\Auth\LoginController;
use Illuminate\Support\Facades\Route;

// Public: login only (no registration by design)
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:10,1')->name('login.attempt');
});

Route::post('/logout', [LoginController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

// Admin area
Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'admin'])
    ->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        // Alerts management
        Route::post('alerts/{alert}/acknowledge', [AlertController::class, 'acknowledge'])
            ->name('alerts.acknowledge');
        Route::post('alerts/{alert}/resolve', [AlertController::class, 'resolve'])
            ->name('alerts.resolve');
        Route::get('alerts', [AlertController::class, 'index'])->name('alerts.index');

        // Device management
        Route::post('devices/{device}/toggle-monitoring', [DeviceController::class, 'toggleMonitoring'])
            ->name('devices.toggle-monitoring');
        Route::post('devices/{device}/test-connection', [DeviceController::class, 'testConnection'])
            ->name('devices.test-connection');
        Route::resource('devices', DeviceController::class);
    });

Route::get('/', fn () => redirect()->route('admin.dashboard'));
