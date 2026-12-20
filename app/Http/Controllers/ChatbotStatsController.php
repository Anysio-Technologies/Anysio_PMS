<?php

namespace App\Http\Controllers;

use Anysio\Chatbot\Models\Conversation;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Chatbot statistics for admins: what people ask, what found no answer, which handbook
 * chapters and lookups are used. Questions are kept 90 days (owner ruling R-10), so that is
 * the longest range; lookups come from the audit log.
 */
class ChatbotStatsController extends Controller
{
    private const RANGES = [7, 30, 90];

    public function index(Request $request)
    {
        if (Gate::denies('super-admin')) {
            return response()->view('errors.403', [], 403);
        }

        $days = in_array((int) $request->query('days'), self::RANGES, true) ? (int) $request->query('days') : 30;
        $from = now()->subDays($days - 1)->startOfDay();

        $conversations = Conversation::query()->where('created_at', '>=', $from)
            ->latest('id')->limit(5000)->get(['id', 'user_id', 'question', 'sources', 'tools', 'found_nothing', 'needs_data', 'rating', 'input_tokens', 'output_tokens', 'created_at']);
        $lookups = AuditLog::query()->where('event', 'like', 'chatbot lookup%')->where('created_at', '>=', $from)
            ->get(['event', 'new_values', 'created_at']);

        $group = fn ($rows) => $rows
            ->groupBy(fn ($c) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', $c->question))))
            ->map(fn ($same) => [
                'question' => $same->first()->question,
                'times' => $same->count(),
                'askers' => $same->pluck('user_id')->filter()->unique()->count(),
                'last_asked' => $same->max('created_at'),
                'latest_id' => $same->max('id'),
            ])
            ->sortByDesc('times')->values();

        $chapters = [];
        foreach ($conversations as $conversation) {
            foreach (array_unique(array_column($conversation->sources ?? [], 'title')) as $title) {
                $chapters[$title] = ($chapters[$title] ?? 0) + 1;
            }
        }
        arsort($chapters);

        $tools = $lookups->groupBy(fn ($log) => $log->new_values['tool'] ?? 'unknown')
            ->map(fn ($logs, $tool) => [
                'tool' => $tool,
                'label' => self::TOOL_LABELS[$tool] ?? $tool,
                'times' => $logs->count(),
                'failed' => $logs->where('event', 'chatbot lookup failed')->count(),
            ])
            ->sortByDesc('times')->values();

        $perDay = [];
        for ($day = $from->copy(); $day->lte(now()); $day->addDay()) {
            $perDay[$day->toDateString()] = 0;
        }
        foreach ($conversations as $conversation) {
            $perDay[$conversation->created_at->toDateString()] = ($perDay[$conversation->created_at->toDateString()] ?? 0) + 1;
        }

        $names = User::whereIn('id', $conversations->pluck('user_id')->filter()->unique())->pluck('name', 'id');

        $total = $conversations->count();
        $unanswered = $conversations->where('found_nothing', true)->count();

        return view('adminSide.chatbotStats.index', [
            'days' => $days,
            'ranges' => self::RANGES,
            'total' => $total,
            'askers' => $conversations->pluck('user_id')->filter()->unique()->count(),
            'unanswered' => $unanswered,
            'unansweredRate' => $total ? round($unanswered / $total * 100) : 0,
            'lookupCount' => $lookups->count(),
            'tokens' => $conversations->sum(fn ($c) => $c->input_tokens + $c->output_tokens),
            'tokensPerQuestion' => (int) round($conversations->whereNotNull('input_tokens')->avg(fn ($c) => $c->input_tokens + $c->output_tokens) ?? 0),
            'needsData' => $conversations->where('needs_data', true)->count(),
            'unansweredQuestions' => $group($conversations->where('found_nothing', true))->take(20),
            'needsDataQuestions' => $group($conversations->where('needs_data', true))->take(20),
            'notHelpful' => $conversations->where('rating', -1)->count(),
            'helpful' => $conversations->where('rating', 1)->count(),
            'notHelpfulQuestions' => $group($conversations->where('rating', -1))->take(20),
            'recent' => $conversations->take(30),
            'names' => $names,
            'topQuestions' => $group($conversations)->take(10),
            'chapters' => array_slice($chapters, 0, 10, true),
            'tools' => $tools,
            'perDay' => $perDay,
        ]);
    }

    /** One question with its answer, sources and lookups, while it is kept (90 days). */
    public function show(int $conversation)
    {
        if (Gate::denies('super-admin')) {
            return response()->view('errors.403', [], 403);
        }

        $conversation = Conversation::findOrFail($conversation);

        return view('adminSide.chatbotStats.show', [
            'conversation' => $conversation,
            'asker' => $conversation->user_id ? User::find($conversation->user_id) : null,
            'toolLabels' => self::TOOL_LABELS,
            'deletedOn' => $conversation->created_at->copy()->addDays((int) config('chatbot.history.retention_days', 90)),
        ]);
    }

    public const TOOL_LABELS = [
        'find_lease' => 'Find a lease',
        'lease_deposit' => 'Lease deposit',
        'invoice_void_check' => 'Can this invoice be voided',
        'lease_balance' => 'Amount owed on a lease',
    ];
}
