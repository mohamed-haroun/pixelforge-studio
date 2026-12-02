<?php

use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\GenerationController;
use App\Http\Controllers\PixelforgeWebhookController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
});

Route::middleware('auth')->group(function () {
    Route::get('/', [GenerationController::class, 'index'])->name('generations.index');
    Route::post('/generations', [GenerationController::class, 'store'])->name('generations.store');
    Route::post('/generations/quote', [GenerationController::class, 'quote'])->name('generations.quote');
    Route::post('/generations/status', [GenerationController::class, 'status'])->name('generations.status');
    Route::get('/generations/{generation}', [GenerationController::class, 'show'])->name('generations.show');
    Route::post('/generations/{generation}/refresh', [GenerationController::class, 'refresh'])->name('generations.refresh');

    Route::get('/billing', [BillingController::class, 'index'])->name('billing.index');
    Route::post('/billing', [BillingController::class, 'store'])->name('billing.store');

    Route::middleware('admin')->get('/admin/report', [ReportController::class, 'index'])->name('admin.report');

    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
});

Route::post('/webhooks/pixelforge', PixelforgeWebhookController::class)->name('webhooks.pixelforge');
