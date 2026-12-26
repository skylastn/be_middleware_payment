<?php

use App\Http\Controllers\Web\DashboardController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::get('/favicon.ico', [DashboardController::class, 'favicon'])->name('branding.favicon');
Route::get('/storage/branding/{filename}', [DashboardController::class, 'brandingAsset'])
    ->where('filename', '[A-Za-z0-9][A-Za-z0-9._-]*')
    ->name('branding.asset');

Route::get('/login', [DashboardController::class, 'index'])->name('login');
Route::post('/logout', [DashboardController::class, 'logout'])->name('logout');

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->name('dashboard.index');

Route::prefix('admin')
    ->name('admin.')
    ->group(function (): void {
        Route::get('/{resource}', [DashboardController::class, 'index'])->name('resources.index');
        Route::get('/{resource}/create', [DashboardController::class, 'index'])->name('resources.create');
        Route::get('/{resource}/{id}', [DashboardController::class, 'index'])->name('resources.show');
        Route::get('/{resource}/{id}/edit', [DashboardController::class, 'index'])->name('resources.edit');
    });
