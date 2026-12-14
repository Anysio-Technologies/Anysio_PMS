<?php
use App\Http\Controllers\RefCodePackageController;
use Illuminate\Support\Facades\Route;

use App\Http\Middleware\ManagedByHub;

Route::middleware(ManagedByHub::class)->group(function () {
    Route::resource('packages', RefCodePackageController::class);
    Route::patch('packages/{id}/restore', [RefCodePackageController::class, 'restore'])->name('packages.restore');
});