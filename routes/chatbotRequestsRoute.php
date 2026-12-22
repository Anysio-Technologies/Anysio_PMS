<?php
use App\Http\Controllers\ChatbotRequestsController;
use Illuminate\Support\Facades\Route;

Route::get('/chatbot-requests', [ChatbotRequestsController::class, 'index'])->name('chatbot-requests.index');
Route::post('/chatbot-requests/sort', [ChatbotRequestsController::class, 'sort'])->name('chatbot-requests.sort');
Route::patch('/chatbot-requests/{chatbotRequest}', [ChatbotRequestsController::class, 'update'])->whereNumber('chatbotRequest')->name('chatbot-requests.update');
