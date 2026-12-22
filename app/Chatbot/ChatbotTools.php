<?php

namespace App\Chatbot;

use Anysio\Chatbot\FormTool;
use Anysio\Chatbot\Services\AnswerCache;
use App\Chatbot\Tools\{EndingLeasesTool, FindLeaseTool, InvoiceVoidCheckTool, LeaseBalanceTool, LeaseDepositTool, PrepareTenantTool, UnpaidInvoicesTool, VacantPlacesTool};
use App\Enums\HandbookBook;
use App\Models\{Setting, User};
use InvalidArgumentException;

/**
 * Every tool the chatbot has in PMS, in one list: adding a class here gives it to the chatbot and shows
 * it on Administration > Chatbot Tools. A tool that is switched off there is not given to the chatbot
 * at all, so the AI cannot use it. Reading photos and the list at the opening are not tools of the AI, but have their switch on the same page.
 */
class ChatbotTools
{
    private const SETTING = 'chatbot_tools';

    public const PHOTOS = 'read_photos';

    private const PHOTOS_TEXT = [
        'label' => 'Read photos',
        'does' => 'Reads a photo the user sends, such as a receipt, a bill or an error message, and answers about it. The photo is not saved. When this is off, the photo button is gone from the chat.',
        'example' => 'Which invoice is this receipt for? (with a photo)',
        'who' => 'Everyone who can use the assistant',
    ];

    /** The list shown when the chat is opened, see ChatbotToday. */
    public const TODAY = 'today_list';

    private const TODAY_TEXT = [
        'label' => "Today's list",
        'does' => 'When staff open the chat, it lists late invoices, leases that have ended and leases that end in the next 60 days. A click on a line shows the records. The AI is not used and it does not count as one of the monthly number.',
        'example' => '',
        'who' => 'Staff on the Agent plan, only what they may see. Not tenants and owners.',
    ];

    /** What people read on the page. "who" describes the check in the tool itself; keep the two together. */
    public const ALL = [
        PrepareTenantTool::class => [
            'label' => 'Fill in a new tenant',
            'does' => 'Opens the Create Tenant page and fills in what the user said. The user checks it and presses Save Tenant.',
            'example' => 'Add a tenant Ali bin Abu, phone 012-345 6789',
            'who' => 'Users with the Tenant: create permission',
        ],
        FindLeaseTool::class => [
            'label' => 'Find a lease',
            'does' => 'Finds leases by tenant name, place or invoice number.',
            'example' => 'Find the lease of Ali',
            'who' => 'Staff who may open leases, for their own account. Tenants see only their own leases.',
        ],
        LeaseDepositTool::class => [
            'label' => 'Lease deposit',
            'does' => 'Explains the deposit of a lease: what was charged, what was paid and why a total is 0.00.',
            'example' => 'Why is the deposit of this lease 0?',
            'who' => 'Staff who may open leases, for their own account. Tenants see only their own leases.',
        ],
        LeaseBalanceTool::class => [
            'label' => 'Amount owed on a lease',
            'does' => 'Lists the unpaid invoices of a lease and the total owed.',
            'example' => 'How much does Ali still owe?',
            'who' => 'Staff who may open leases and invoices, for their own account. Tenants see only their own.',
        ],
        UnpaidInvoicesTool::class => [
            'label' => 'Who still owes money',
            'does' => 'Counts the unpaid invoices of all leases, adds them up and shows the ones that are due longest.',
            'example' => 'Who still owes rent?',
            'who' => 'Staff who may open invoices, for their own account. Tenants see only their own.',
        ],
        EndingLeasesTool::class => [
            'label' => 'Leases that end soon',
            'does' => 'Lists the running leases that end in the next 60 days, or in the period the user names.',
            'example' => 'Which leases end next month?',
            'who' => 'Staff who may open leases, for their own account. Tenants see only their own leases.',
        ],
        VacantPlacesTool::class => [
            'label' => 'Vacant rooms and units',
            'does' => 'Counts and lists the rooms, units and properties that nobody rents now.',
            'example' => 'Which rooms are vacant?',
            'who' => 'Staff who may open the Property page, for their own account. Not tenants and owners.',
        ],
        InvoiceVoidCheckTool::class => [
            'label' => 'Can this invoice be voided',
            'does' => 'Checks whether an invoice can be voided and what blocks it. It never voids the invoice.',
            'example' => 'Can I void INV00785?',
            'who' => 'Staff who may open invoices, for their own account. Tenants see only their own.',
        ],
    ];

    /** @return list<class-string> The tools the chatbot gets. */
    public function enabled(): array
    {
        $off = $this->off();

        return array_values(array_filter(array_keys(self::ALL), fn (string $class) => !in_array(app($class)->name(), $off, true)));
    }

    /** @return array<string, array{name: string, label: string, does: string, example: string, who: string, fills: list<string>, group: 'form'|'lookup'|'photo'|'today', on: bool}> By tool name. */
    public function describe(): array
    {
        $off = $this->off();
        $tools = [];
        foreach (self::ALL as $class => $text) {
            $tool = app($class);
            $tools[$tool->name()] = $text + [
                'name' => $tool->name(),
                'group' => $tool instanceof FormTool ? 'form' : 'lookup',
                'fills' => $tool instanceof FormTool ? array_values(array_column($tool->fields(), 'label')) : [],
                'on' => !in_array($tool->name(), $off, true),
            ];
        }
        $tools[self::PHOTOS] = self::PHOTOS_TEXT + ['name' => self::PHOTOS, 'group' => 'photo', 'fills' => [], 'on' => !in_array(self::PHOTOS, $off, true)];
        $tools[self::TODAY] = self::TODAY_TEXT + ['name' => self::TODAY, 'group' => 'today', 'fills' => [], 'on' => !in_array(self::TODAY, $off, true)];

        return $tools;
    }

    /** Photos are read only when the server allows them (CHATBOT_IMAGES), the switch is on and the company's plan has them. */
    public function applyPhotoSwitch(bool $inPlan = true): void
    {
        config(['chatbot.images.enabled' => $inPlan && config('chatbot.images.allowed') && !in_array(self::PHOTOS, $this->off(), true)]);
    }

    /** @return array<string, string> Name => label, of the tools, of reading photos and of the list at the opening. */
    public static function labels(): array
    {
        $labels = [];
        foreach (self::ALL as $class => $text) {
            $labels[app($class)->name()] = $text['label'];
        }

        return $labels + [self::PHOTOS => self::PHOTOS_TEXT['label'], self::TODAY => self::TODAY_TEXT['label']];
    }

    public function isOn(string $name): bool
    {
        return !in_array($name, $this->off(), true);
    }

    /** Switches a tool on or off for everyone. */
    public function switch(string $name, bool $on): void
    {
        if (!isset(self::labels()[$name])) {
            throw new InvalidArgumentException("Unknown chatbot tool {$name}.");
        }

        $off = array_values(array_diff($this->off(), [$name]));
        if (!$on) $off[] = $name;
        Setting::updateOrCreate(['user_id' => self::owner()->id, 'key' => self::SETTING], ['value' => ['off' => $off], 'is_active' => true]);

        // Remembered answers may say the chatbot can or cannot do this.
        foreach (HandbookBook::cases() as $book) {
            app(AnswerCache::class)->flush(HandbookChatbot::systemOf($book));
        }
    }

    /** @return list<string> */
    private function off(): array
    {
        $owner = self::owner();
        $setting = $owner ? Setting::where('user_id', $owner->id)->where('key', self::SETTING)->first() : null;

        return array_values((array) ($setting?->value['off'] ?? []));
    }

    /** System-wide settings sit on the first platform admin (as SettingService does for early payment). */
    public static function owner(): ?User
    {
        return User::where('role', User::ROLE_ADMIN)->oldest()->orderBy('id')->first();
    }
}
