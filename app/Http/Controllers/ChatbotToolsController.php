<?php

namespace App\Http\Controllers;

use App\Chatbot\{ChatbotAllowance, ChatbotTools};
use App\Models\{AuditLog, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** What the chatbot can do in PMS, how often it is used, and a switch for each tool. Platform admin only. */
class ChatbotToolsController extends Controller
{
    private const COMPANY_ROLES = [User::ROLE_AGENT_ADMIN, User::ROLE_OWNER_ADMIN];

    public function index(ChatbotTools $tools, ChatbotAllowance $allowance)
    {
        if (Gate::denies('super-admin')) {
            return response()->view('errors.403', [], 403);
        }

        $since = now()->subDays(29)->startOfDay();
        $used = AuditLog::query()->where(fn ($q) => $q->where('event', 'like', 'chatbot lookup%')->orWhere('event', 'like', 'chatbot form prepared%'))
            ->where('created_at', '>=', $since)->get(['new_values'])
            ->countBy(fn ($log) => $log->new_values['tool'] ?? '');
        $used[ChatbotTools::PHOTOS] = AuditLog::where('event', 'chatbot question')->where('created_at', '>=', $since)->where('new_values->photo', true)->count();

        $accounts = User::whereIn('role', self::COMPANY_ROLES)->orderBy('name')->get(['id', 'name', 'email']);

        return view('adminSide.chatbotTools.index', [
            'tools' => $tools->describe(),
            'used' => $used,
            'monthly' => $allowance->monthly(),
            'companies' => $allowance->companies($accounts->pluck('id')),
            'accounts' => $accounts,
        ]);
    }

    public function update(Request $request, ChatbotTools $tools, string $tool)
    {
        if (Gate::denies('super-admin')) {
            return redirect()->back()->with('error', 'You have no permission.');
        }
        abort_unless(isset(ChatbotTools::labels()[$tool]), 404);

        $on = $request->validate(['on' => ['required', 'boolean']])['on'];
        $tools->switch($tool, (bool) $on);

        return redirect()->route('admin.chatbot-tools.index')
            ->with('success', '"'.ChatbotTools::labels()[$tool].'" is now '.($on ? 'on.' : 'off. The chatbot can no longer use it.'));
    }

    /** Sets a company's plan: off, Basic or Agent. */
    public function plan(Request $request, ChatbotAllowance $allowance)
    {
        if (Gate::denies('super-admin')) {
            return redirect()->back()->with('error', 'You have no permission.');
        }

        $data = $request->validate([
            'company' => ['required', Rule::exists('users', 'id')->whereIn('role', self::COMPANY_ROLES)],
            'plan' => ['required', Rule::in(array_keys(ChatbotAllowance::PLANS))],
        ]);
        $allowance->setPlan($data['company'], $data['plan']);
        $name = User::whereKey($data['company'])->value('name');

        return redirect()->route('admin.chatbot-tools.index')->with('success', match ($data['plan']) {
            ChatbotAllowance::OFF => "The assistant is now off for {$name}. Its staff, owners and tenants no longer see it.",
            ChatbotAllowance::BASIC => "{$name} is now on Basic: answers from the handbook only.",
            ChatbotAllowance::AGENT => "{$name} is now on Agent.",
        });
    }

    /** The monthly lookups, photos and form fills: for every company, or for one ("company") that gets its own number. */
    public function allowance(Request $request, ChatbotAllowance $allowance)
    {
        if (Gate::denies('super-admin')) {
            return redirect()->back()->with('error', 'You have no permission.');
        }

        $number = ['integer', 'min:0', 'max:'.ChatbotAllowance::MAX];
        if (!$request->has('company')) {
            $monthly = (int) $request->validate(['monthly' => ['required', ...$number]])['monthly'];
            $allowance->setMonthly($monthly);

            return redirect()->route('admin.chatbot-tools.index')->with('success', "Each company now has {$monthly} lookups, photos and form fills a month.");
        }

        $data = $request->validate([
            'company' => ['required', Rule::exists('users', 'id')->whereIn('role', self::COMPANY_ROLES)],
            'company_monthly' => ['nullable', ...$number],
        ], [], ['company_monthly' => 'monthly number']);
        $monthly = filled($data['company_monthly'] ?? null) ? (int) $data['company_monthly'] : null;
        $allowance->setCompany($data['company'], $monthly);
        $name = User::whereKey($data['company'])->value('name');

        return redirect()->route('admin.chatbot-tools.index')->with('success', $monthly === null
            ? "{$name} now uses the number for every company."
            : "{$name} now has {$monthly} lookups, photos and form fills a month.");
    }
}
