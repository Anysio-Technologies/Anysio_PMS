<?php
use App\Http\Controllers\ChatbotToolsController;
use Illuminate\Support\Facades\Route;

Route::get('/chatbot-tools', [ChatbotToolsController::class, 'index'])->name('chatbot-tools.index');
Route::put('/chatbot-tools/allowance', [ChatbotToolsController::class, 'allowance'])->name('chatbot-tools.allowance');
Route::patch('/chatbot-tools/plan', [ChatbotToolsController::class, 'plan'])->name('chatbot-tools.plan');
Route::patch('/chatbot-tools/{tool}', [ChatbotToolsController::class, 'update'])->name('chatbot-tools.update');
