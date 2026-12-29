<?php

declare(strict_types=1);

use Ahmedgamal\Zatca\Http\Controllers\ZatcaUiController;
use Illuminate\Support\Facades\Route;

Route::get('/settings', [ZatcaUiController::class, 'index'])->name('settings');
Route::post('/settings', [ZatcaUiController::class, 'update'])->name('settings.update');
Route::post('/preflight', [ZatcaUiController::class, 'preflight'])->name('preflight');
