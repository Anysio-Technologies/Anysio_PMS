<?php

namespace App\Http\Controllers;

use App\Chatbot\ChatbotRequests;
use App\Models\ChatbotRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache, Gate};
use Illuminate\Validation\Rule;
use Throwable;

/** What customers ask the chatbot for and it cannot do yet, and what the platform admin decided. Platform admin only. */
class ChatbotRequestsController extends Controller
{
    private const RANGES = [7, 30, 90];

    public function index(Request $request, ChatbotRequests $requests)
    {
        if (Gate::denies('super-admin')) {
            return response()->view('errors.403', [], 403);
        }

        $days = in_array((int) $request->query('days'), self::RANGES, true) ? (int) $request->query('days') : 30;
        $rows = $requests->since(now()->subDays($days - 1)->startOfDay());

        return view('adminSide.chatbotRequests.index', [
            'days' => $days,
            'ranges' => self::RANGES,
            'rows' => $rows,
            'waiting' => $requests->waiting(),
            // The most asked one that can be built and nobody decided about.
            'suggested' => $rows->first(fn ($row) => $row['request']->decision === 'undecided' && in_array($row['request']->kind, ['lookup', 'form'], true)),
        ]);
    }

    /** Lets the AI group the questions that are not grouped yet. */
    public function sort(ChatbotRequests $requests)
    {
        if (Gate::denies('super-admin')) {
            return redirect()->back()->with('error', 'You have no permission.');
        }

        // One at a time: a second click would make the same groups again.
        $lock = Cache::lock('chatbot-requests-sort', 120);
        if (!$lock->get()) {
            return redirect()->back()->with('error', 'The questions are being grouped already. Please wait a moment.');
        }
        try {
            $sorted = $requests->sort();
        } catch (Throwable $e) {
            report($e);

            return redirect()->back()->with('error', 'The questions could not be grouped now. Nothing was changed. Please try again in a few minutes.');
        } finally {
            $lock->release();
        }

        return redirect()->back()->with('success', $sorted === 1 ? '1 question was grouped.' : "{$sorted} questions were grouped.");
    }

    public function update(Request $request, int $chatbotRequest)
    {
        if (Gate::denies('super-admin')) {
            return redirect()->back()->with('error', 'You have no permission.');
        }

        $chatbotRequest = ChatbotRequest::findOrFail($chatbotRequest);
        $decision = $request->validate(['decision' => ['required', Rule::in(array_keys(ChatbotRequests::DECISIONS))]])['decision'];
        $chatbotRequest->update(['decision' => $decision]);

        return redirect()->back()->with('success', "\"{$chatbotRequest->title}\": ".ChatbotRequests::DECISIONS[$decision].'.');
    }
}
