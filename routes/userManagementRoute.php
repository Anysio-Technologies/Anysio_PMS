<?php
use App\Http\Controllers\UserManagementController;
use Illuminate\Support\Facades\Route;

use App\Http\Middleware\ManagedByHub;

Route::resource('userManagement', UserManagementController::class)->middleware(['can:super-admin', ManagedByHub::class]);
Route::get('display-receipt/{filename}', [UserManagementController::class, 'displayReceipt'])
    ->name('receipt.display')
    ->where('filename', '.*');
Route::middleware(ManagedByHub::class)->group(function () {
    Route::patch('payments/{payment}/approve', [UserManagementController::class, 'approve'])->name('payments.approve');
    Route::patch('payments/{payment}/reject', [UserManagementController::class, 'reject'])->name('payments.reject');
    Route::post('boost-lease', [UserManagementController::class, 'boostLease'])->name('boost.lease');
});
