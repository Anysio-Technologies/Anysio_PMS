<?php
use App\Http\Controllers\AuditLogController;
use Illuminate\Support\Facades\Route;

// Every account's changes are in here, so only the platform super admin may open it.
Route::middleware('can:super-admin')->group(function () {
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit.index');
    Route::post('/audit-logs/{auditLog}/details', [AuditLogController::class, 'details'])->middleware('throttle:10,1')->name('audit.details');
});
