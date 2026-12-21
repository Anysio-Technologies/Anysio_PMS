<?php
use App\Http\Controllers\LeaseController;
use Illuminate\Support\Facades\Route;

Route::get('leases/tenant-search', [LeaseController::class, 'tenantSearch'])->name('leases.tenant-search');
Route::post('leases/preview-template', [LeaseController::class, 'previewTemplate'])->name('leases.preview-template');
Route::get('leases/{lease}/checkout-preview', [LeaseController::class, 'checkoutPreview'])->name('leases.checkout-preview');
Route::get('leases/{lease}/agreement-content', [LeaseController::class, 'agreementContent'])->name('leases.agreement-content');
Route::get('leases/{lease}/view-cert', [LeaseController::class, 'viewCert'])->name('leases.view-cert')->middleware('auth');
Route::get('leases/{lease}/cert-file', [LeaseController::class, 'showCertFile'])->name('leases.cert-file');
Route::post('leases/{lease}/upload-stamping', [LeaseController::class, 'uploadStamping'])->name('leases.upload-stamping');
Route::get('get-units/{propertyId}', [LeaseController::class, 'getUnits'])->name('get-units');
Route::get('get-rooms/{unitId}', [LeaseController::class, 'getRooms'])->name('get-rooms');
Route::get('leases/{lease}/charges', [\App\Http\Controllers\LeaseChargeController::class, 'edit'])->name('leases.charges.edit');
Route::put('leases/{lease}/charges', [\App\Http\Controllers\LeaseChargeController::class, 'update'])->name('leases.charges.update');
Route::patch('leases/{lease}/cancel', [LeaseController::class, 'cancel'])->name('leases.cancel');
Route::get('leases/{lease}/cancel/unpaid-invoices', [LeaseController::class, 'cancelPreview'])->name('leases.cancel.unpaid-invoices');
Route::get('leases/{lease}/undo-checkout', [LeaseController::class, 'undoCheckoutPreview'])->name('leases.undo-checkout.preview');
Route::patch('leases/{lease}/undo-checkout', [LeaseController::class, 'undoCheckout'])->name('leases.undo-checkout');
Route::resource('leases', LeaseController::class);
Route::post('leases/{lease}/checkout-charges', [\App\Http\Controllers\CheckoutChargeController::class, 'store'])->name('leases.checkout-charges.store');
Route::delete('leases/{lease}/checkout-charges/{invoice}', [\App\Http\Controllers\CheckoutChargeController::class, 'destroy'])->name('leases.checkout-charges.destroy');
