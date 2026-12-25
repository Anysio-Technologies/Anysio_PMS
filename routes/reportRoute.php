<?php

use App\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

Route::prefix('reports')->name('reports.')->controller(ReportController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->name('create');
    Route::middleware('throttle:30,1,reports-save')->group(function () {
        Route::post('/', 'store')->name('store');
        Route::put('/{report}', 'update')->name('update');
        Route::delete('/{report}', 'destroy')->name('destroy');
    });
    // Running a report reads many records, so each person gets a limited number a minute.
    Route::middleware('throttle:90,1,reports-run')->group(function () {
        Route::post('/preview', 'preview')->name('preview');
        Route::get('/choices', 'choices')->name('choices');
        Route::get('/{report}/data', 'data')->name('data');
        Route::get('/{report}/document', 'document')->name('document');
    });
    Route::get('/{report}', 'show')->name('show');
    Route::get('/{report}/edit', 'edit')->name('edit');
});
