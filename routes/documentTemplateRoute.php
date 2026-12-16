<?php

use App\Http\Controllers\DocumentTemplateController;
use Illuminate\Support\Facades\Route;

Route::resource('document-templates', DocumentTemplateController::class);
Route::post('/document-templates/{documentTemplate}/activate', [DocumentTemplateController::class, 'activate'])
      ->name('document-templates.activate');
Route::post('/document-templates/{documentTemplate}/deactivate', [DocumentTemplateController::class, 'deactivate'])
      ->name('document-templates.deactivate');
