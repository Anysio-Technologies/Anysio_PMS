<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One thing customers ask the chatbot for and it cannot do yet. See App\Chatbot\ChatbotRequests. */
class ChatbotRequest extends Model
{
    protected $fillable = ['title', 'kind', 'decision'];

    protected $attributes = ['decision' => 'undecided'];
}
