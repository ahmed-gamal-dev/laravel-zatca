<?php

declare(strict_types=1);

use Ahmedgamal\Zatca\Http\Controllers\ZatcaApiController;
use Illuminate\Support\Facades\Route;

Route::get('/settings', [ZatcaApiController::class, 'showSettings'])->name('settings.show');
Route::put('/settings', [ZatcaApiController::class, 'updateSettings'])->name('settings.update');
Route::post('/onboard', [ZatcaApiController::class, 'onboard'])->name('onboard');
Route::post('/preflight', [ZatcaApiController::class, 'preflight'])->name('preflight');
