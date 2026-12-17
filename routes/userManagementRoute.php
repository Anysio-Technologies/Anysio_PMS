<?php
use App\Http\Controllers\UserManagementController;
use Illuminate\Support\Facades\Route;

use App\Http\Middleware\ManagedByHub;

// Users and Packages are managed on the Anysio Hub (Admin > Users, Products & plans); only these PMS actions remain.
Route::get('display-receipt/{filename}', [UserManagementController::class, 'displayReceipt'])
    ->name('receipt.display')
    ->where('filename', '.*');
Route::middleware(ManagedByHub::class)->group(function () {
    Route::post('boost-lease', [UserManagementController::class, 'boostLease'])->name('boost.lease');
});
