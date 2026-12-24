<?php

use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoicePrintController;
use Illuminate\Support\Facades\Route;

Route::get('/invoices/statement', [InvoiceController::class, 'statement'])->name('invoices.statement');
Route::get('/leases/{lease}/invoice-statement', [InvoiceController::class, 'statement'])->name('leases.invoice-statement');
Route::get('/invoices/statement/document', [InvoiceController::class, 'statementDocument'])->name('invoices.statement.document');
Route::get('/leases/{lease}/invoice-statement/document', [InvoiceController::class, 'statementDocument'])->name('leases.invoice-statement.document');
Route::get('/invoices/print-list', [InvoicePrintController::class, 'list'])->name('invoices.print-list');
Route::post('/invoices/print-documents', [InvoicePrintController::class, 'documents'])->name('invoices.print-documents');
Route::get('/invoices/rows', [InvoiceController::class, 'indexRows'])->name('invoices.rows');
Route::resource('invoices', InvoiceController::class);
Route::get('/leases/{lease}/invoice-rows', [InvoiceController::class, 'leaseRows'])->name('invoices.lease-rows');
Route::get('/places/{type}/{id}/invoice-rows', [InvoiceController::class, 'placeRows'])
    ->whereIn('type', ['property', 'unit', 'room'])->name('invoices.place-rows');
Route::get('/owners/{owner}/invoice-rows', [InvoiceController::class, 'ownerRows'])->name('invoices.owner-rows');
Route::get('/tenants/{tenant}/invoice-rows', [InvoiceController::class, 'tenantRows'])->name('invoices.tenant-rows');
Route::get('/invoices/{invoice}/document-data', [InvoiceController::class, 'documentData'])->name('invoices.document-data');
Route::get('/invoices/{invoice}/receipts/{transaction}/document-data', [InvoiceController::class, 'receiptData'])->name('invoices.receipt-data');
Route::patch('/invoices/{invoice}/format', [InvoiceController::class, 'changeFormat'])->name('invoices.format');
Route::post('/invoices/{invoice}/payment', [InvoiceController::class, 'recordPayment'])->name('invoices.payment');
Route::post('/leases/{lease}/invoices/manual', [InvoiceController::class, 'storeManualInvoice'])->name('invoices.store-manual');
Route::post('/leases/{lease}/charges/{chargeId}/regenerate-invoice', [InvoiceController::class, 'regenerateChargeInvoice'])->name('invoices.regenerate-charge');
Route::post('/leases/{lease}/invoices/generate', [InvoiceController::class, 'generateInvoice'])->name('invoices.generate');
Route::post('/invoices/{invoice}/reject-payment', [InvoiceController::class, 'rejectPayment'])->name('invoices.reject-payment');
Route::patch('/invoices/{invoice}/void', [InvoiceController::class, 'void'])->name('invoices.void');
Route::post('/invoices/generate-auto-invoice/{lease}', [InvoiceController::class, 'generateAutoInvoice'])->name('invoices.generate-auto-invoice');
