<?php

namespace App\Http\Controllers;

use App\Models\{Invoice, Lease};
use App\Services\PaymentReminderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, Gate};
use Illuminate\Validation\Rule;

class PaymentReminderController extends Controller
{
    private const SEND = 'invoice.send payment reminder';
    private const EDIT_TEMPLATES = 'invoice.edit reminder templates';

    public function __construct(private readonly PaymentReminderService $reminders) {}

    public function index(Request $request)
    {
        if (!$this->allowed('invoice.tab')) return view('errors.403');

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'stage' => ['nullable', Rule::in(array_keys(config('payment-reminders.stages')))],
        ]);
        $account = get_effective_user();

        return view('adminSide.payment-reminders.index', $this->reminders->page(
            Auth::id(), $account?->id, Gate::allows('super-admin'), $filters, max(1, $request->integer('page', 1))) + [
                'filters' => $filters,
                'canSend' => $this->allowed(self::SEND),
                'canEditTemplates' => $this->allowed(self::SEND, self::EDIT_TEMPLATES),
                'settings' => $this->reminders->templates($account),
            ]);
    }

    public function drafts(Request $request)
    {
        if (!$this->allowed('invoice.tab', self::SEND)) return $this->denied();
        $data = $request->validate([
            'lease_ids' => ['required', 'array', 'max:'.PaymentReminderService::PER_PAGE],
            'lease_ids.*' => ['required', 'string', 'distinct', 'max:26'],
        ]);

        return response()->json(['drafts' => $this->reminders->drafts(
            $data['lease_ids'], Auth::id(), get_effective_user(), Gate::allows('super-admin'))]);
    }

    public function send(Request $request)
    {
        if (!$this->allowed('invoice.tab', self::SEND)) return $this->denied();
        $data = $request->validate([
            'batch_id' => ['required', 'ulid'],
            'reminders' => ['required', 'array', 'max:'.PaymentReminderService::PER_PAGE],
            'reminders.*.lease_id' => ['required', 'string', 'distinct', 'max:26'],
            'reminders.*.language' => ['required', Rule::in(array_keys(config('payment-reminders.languages')))],
            'reminders.*.balance' => ['required', 'integer', 'min:1'],
            'reminders.*.message' => ['required', 'string', 'max:2000'],
        ], ['reminders.*.message.required' => 'A reminder has no message. Write one, or remove that tenant.',
            'reminders.*.message.max' => 'A message can have at most 2,000 characters.']);

        $result = $this->reminders->send($data['reminders'], $data['batch_id'], $request->user(), get_effective_user(), Gate::allows('super-admin'));
        $skipped = collect($result['skipped'])->map(fn ($item) => $item['tenant'].' ('.$item['reason'].')')->implode('; ');
        $message = $result['sent'] === 0 ? 'No reminder was sent.'
            : $result['sent'].($result['sent'] === 1 ? ' reminder sent.' : ' reminders sent.');
        if ($skipped !== '') $message .= ' Not sent: '.$skipped.'.';
        session()->flash($result['sent'] === 0 ? 'error' : 'success', $message);

        return response()->json(['message' => $message] + $result);
    }

    public function whatsapp(Request $request)
    {
        if (!$this->allowed('invoice.tab', self::SEND)) return $this->denied();
        $data = $request->validate([
            'batch_id' => ['required', 'ulid'],
            'lease_id' => ['required', 'string', 'max:26'],
            'language' => ['required', Rule::in(array_keys(config('payment-reminders.languages')))],
            'balance' => ['required', 'integer', 'min:1'],
            'message' => ['required', 'string', 'max:2000'],
        ]);
        $result = $this->reminders->openWhatsApp($data, $data['batch_id'], $request->user(), get_effective_user(), Gate::allows('super-admin'));

        return $result['url'] ? response()->json(['url' => $result['url']])
            : response()->json(['message' => 'WhatsApp was not opened: '.$result['reason'].'.'], 422);
    }

    public function history(Lease $lease)
    {
        if (!$this->allowed('invoice.tab')) return $this->denied();
        abort_unless(Invoice::statementLeases(Auth::id(), get_effective_user()?->id, Gate::allows('super-admin'))->whereKey($lease->id)->exists(), 404);

        return response()->json(['reminders' => $this->reminders->history($lease)]);
    }

    public function updateTemplates(Request $request)
    {
        if (!$this->allowed('invoice.tab', self::SEND, self::EDIT_TEMPLATES)) return redirect()->back()->with('error', 'You have no permission.');
        $languages = array_keys(config('payment-reminders.languages'));
        $rules = ['default_language' => ['required', Rule::in($languages)]];
        foreach (array_keys(config('payment-reminders.stages')) as $stage) {
            foreach ($languages as $language) {
                $name = config("payment-reminders.stages.{$stage}.label").', '.config("payment-reminders.languages.{$language}");
                $rules["templates.{$stage}.{$language}"] = ['bail', 'required', 'string', 'max:1500', function ($attribute, $value, $fail) use ($name) {
                    if ($problem = $this->reminders->placeholderProblem($value)) $fail("{$name}: {$problem}");
                }];
            }
        }
        $data = $request->validate($rules, ['required' => 'Every reminder template needs a message.', 'max' => 'A template can have at most 1,500 characters.']);
        $this->reminders->saveTemplates(get_effective_user(), $data);

        return redirect()->back()->with('success', 'Reminder templates saved.');
    }

    private function allowed(string ...$abilities): bool
    {
        return Gate::allows('super-admin') || collect($abilities)->every(fn ($ability) => Gate::allows($ability));
    }

    private function denied()
    {
        return response()->json(['message' => 'You have no permission.'], 403);
    }
}
