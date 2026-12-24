<?php

use App\Http\Controllers\TrialBalanceController;
use Illuminate\Support\Facades\Route;

Route::get('/trial-balance', [TrialBalanceController::class, 'index'])->name('trial-balance.index');
Route::get('/trial-balance/entries', [TrialBalanceController::class, 'entries'])->name('trial-balance.entries');
Route::post('/trial-balance/checks', [TrialBalanceController::class, 'markChecked'])->name('trial-balance.check');
Route::put('/trial-balance/accounts', [TrialBalanceController::class, 'updateAccounts'])->name('trial-balance.accounts');
