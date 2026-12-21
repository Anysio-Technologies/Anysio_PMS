<?php

namespace App\Http\Middleware;

use App\Chatbot\ChatbotAllowance;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Refuses the chatbot's requests from a company it is switched off for (a page may still be open from before). */
class EnsureChatbotIsOn
{
    public function __construct(private ChatbotAllowance $allowance) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $this->allowance->isOnFor($request->user())
            ? $next($request)
            : response()->json(['message' => 'The Anysio Assistant is not switched on for this account.'], 403);
    }
}
