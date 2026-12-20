<?php

use App\Http\Controllers\SmartScanAddonController;
use Illuminate\Support\Facades\Route;

// Smart Scan add-on: buy, turn off, and the super admin's monthly price.
Route::get('/smart-scan/add-on', [SmartScanAddonController::class, 'show'])->name('smart-scan.add-on');
Route::post('/smart-scan/add-on', [SmartScanAddonController::class, 'store'])->middleware('throttle:10,1')->name('smart-scan.add-on.store');
Route::post('/smart-scan/add-on/cancel', [SmartScanAddonController::class, 'cancel'])->name('smart-scan.add-on.cancel');
Route::post('/smart-scan/add-on/resume', [SmartScanAddonController::class, 'resume'])->name('smart-scan.add-on.resume');
Route::patch('/smart-scan/price', [SmartScanAddonController::class, 'updatePrice'])->name('smart-scan.price.update');
