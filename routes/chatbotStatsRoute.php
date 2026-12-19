<?php
use App\Http\Controllers\ChatbotStatsController;
use Illuminate\Support\Facades\Route;

Route::get('/chatbot-stats', [ChatbotStatsController::class, 'index'])->name('chatbot-stats.index');
Route::get('/chatbot-stats/{conversation}', [ChatbotStatsController::class, 'show'])->whereNumber('conversation')->name('chatbot-stats.show');
