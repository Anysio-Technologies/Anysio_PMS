<?php

use App\Http\Controllers\PaymentReminderController;
use Illuminate\Support\Facades\Route;

Route::get('/payment-reminders', [PaymentReminderController::class, 'index'])->name('payment-reminders.index');
Route::post('/payment-reminders/drafts', [PaymentReminderController::class, 'drafts'])->name('payment-reminders.drafts');
Route::post('/payment-reminders/send', [PaymentReminderController::class, 'send'])->middleware('throttle:20,1')->name('payment-reminders.send');
Route::post('/payment-reminders/whatsapp', [PaymentReminderController::class, 'whatsapp'])->middleware('throttle:60,1')->name('payment-reminders.whatsapp');
Route::put('/payment-reminders/templates', [PaymentReminderController::class, 'updateTemplates'])->name('payment-reminders.templates');
Route::get('/payment-reminders/leases/{lease}', [PaymentReminderController::class, 'history'])->name('payment-reminders.history');
