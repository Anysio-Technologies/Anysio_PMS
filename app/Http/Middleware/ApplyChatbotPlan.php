<?php

namespace App\Http\Middleware;

use App\Chatbot\ChatbotAllowance;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The chatbot's requests follow the company's plan: refused when it is off, no photos on Basic (a page may still be open from before). */
class ApplyChatbotPlan
{
    public function __construct(private ChatbotAllowance $allowance) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $this->allowance->openFor($request->user())
            ? $next($request)
            : response()->json(['message' => 'The Anysio Assistant is not switched on for this account.'], 403);
    }
}
