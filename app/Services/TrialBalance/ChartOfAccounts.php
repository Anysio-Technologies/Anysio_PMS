<?php

namespace App\Services\TrialBalance;

use App\FeeTypeCategory;
use App\Models\{FeeType, Setting};
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * The accounts of one management company, with their numbers. Fee types with the same name and
 * category share one account. The company can change the numbers and where each fee goes.
 */
final class ChartOfAccounts
{
    public const SETTING_KEY = 'trial_balance_accounts';
    public const GROUPS = ['assets' => 'Assets', 'liabilities' => 'Liabilities', 'income' => 'Income', 'check' => 'To Check'];
    public const OWNERS_PAYABLE = 'owners_payable';
    public const OTHER_FEES = 'fee:none';
    public const DESTINATIONS = ['income' => 'Income', LedgerLines::DEPOSITS => 'Deposits Held (liability)', self::OWNERS_PAYABLE => 'Payable to Owners (liability)'];
    private const NUMBER = '/^[A-Za-z0-9\/.-]{1,20}$/D';

    private const FIXED = [
        LedgerLines::CASH => ['assets', '1000/000', 'Cash on Hand'],
        LedgerLines::BANK => ['assets', '1010/000', 'Bank'],
        LedgerLines::RECEIVABLE_OWNERS => ['assets', '1100/000', 'Receivable from Owners'],
        LedgerLines::RECEIVABLE_TENANTS => ['assets', '1110/000', 'Receivable from Tenants'],
        LedgerLines::DEPOSITS => ['liabilities', '2000/000', 'Deposits Held'],
        LedgerLines::WALLET => ['liabilities', '2010/000', 'Wallet Credit Held'],
        self::OWNERS_PAYABLE => ['liabilities', '2020/000', 'Payable to Owners'],
        self::OTHER_FEES => ['income', '4900/000', 'Other Charges'],
        LedgerLines::DEDUCTIONS => ['income', '4910/000', 'Check-out Deductions'],
        LedgerLines::DIFFERENCE => ['check', '9999/000', 'Difference to Check'],
    ];

    /** First part of a fee account's number; the second part counts up inside the category, oldest fee type first. */
    private const FEE_NUMBERS = ['rent' => 4000, 'management' => 4100, 'utility' => 4200, 'service' => 4300,
        'penalty' => 4400, 'item' => 4500, 'invoice' => 4600, 'deposit' => 4700];

    /** @var Collection<string, array{key: string, group: string, number: string, name: string}> */
    private Collection $accounts;
    /** @var Collection<int, array{key: string, name: string, category: string, goes_to: string, ids: array}> */
    private Collection $fees;
    /** @var array<string, string> fee type id => account key */
    private array $feeAccounts = [];

    private function __construct() {}

    /** @param array $usedFeeTypeIds Fee types on the invoices, in case one is no longer in the company's own list. */
    public static function for(string $managerId, array $usedFeeTypeIds = []): self
    {
        $saved = Setting::where('user_id', $managerId)->where('key', self::SETTING_KEY)->first()?->value ?? [];
        $chart = new self;
        $counts = [];
        $chart->fees = FeeType::query()->where(fn ($q) => $q->forAccount($managerId)->orWhereIn('id', $usedFeeTypeIds))
            ->orderBy('id')->get(['id', 'name', 'category'])
            ->groupBy(fn (FeeType $fee) => self::category($fee).'|'.mb_strtolower(trim($fee->name)))
            ->map(function (Collection $same) use ($saved, &$counts) {
                $first = $same->first();
                $category = self::category($first);
                $counts[$category] = ($counts[$category] ?? 0) + 1;
                $key = 'fee:'.$first->id;
                $goesTo = data_get($saved, ['fees', $key]);

                return ['key' => $key, 'name' => $first->name, 'category' => $category, 'ids' => $same->pluck('id')->all(),
                    'number' => sprintf('%d/%03d', self::FEE_NUMBERS[$category] ?? 4800, $counts[$category]),
                    'goes_to' => isset(self::DESTINATIONS[$goesTo]) ? $goesTo : ($category === FeeTypeCategory::DEPOSIT->value ? LedgerLines::DEPOSITS : 'income')];
            })->values();

        $account = fn (string $key, string $group, string $number, string $name) => [
            'key' => $key, 'group' => $group, 'number' => data_get($saved, ['numbers', $key]) ?: $number, 'name' => $name];
        $chart->accounts = collect(self::FIXED)->map(fn (array $fixed, string $key) => $account($key, ...$fixed));
        foreach ($chart->fees as $fee) {
            $target = $fee['goes_to'] === 'income' ? $fee['key'] : $fee['goes_to'];
            foreach ($fee['ids'] as $id) $chart->feeAccounts[$id] = $target;
            if ($target === $fee['key']) $chart->accounts[$target] = $account($target, 'income', $fee['number'], $fee['name']);
        }
        $order = array_flip(array_keys(self::GROUPS));
        $chart->accounts = $chart->accounts->sort(fn ($a, $b) => [$order[$a['group']], $a['number']] <=> [$order[$b['group']], $b['number']]);

        return $chart;
    }

    private static function category(FeeType $fee): string
    {
        return $fee->category instanceof \BackedEnum ? $fee->category->value : (string) $fee->category;
    }

    /** The account a ledger line belongs to. */
    public function keyFor(string $account, ?string $feeTypeId): string
    {
        return $account === LedgerLines::FEE ? ($this->feeAccounts[$feeTypeId] ?? self::OTHER_FEES) : $account;
    }

    /** @return Collection<string, array> */
    public function accounts(): Collection
    {
        return $this->accounts;
    }

    public function fees(): Collection
    {
        return $this->fees;
    }

    /** Fee types that end up in this account; null in the list stands for items without a fee type. */
    public function feeTypesOf(string $key): array
    {
        return array_map('strval', array_keys($this->feeAccounts, $key, true));
    }

    public function knownFeeTypes(): array
    {
        return array_map('strval', array_keys($this->feeAccounts));
    }

    /** Validation of the Accounts window. */
    public function rules(): array
    {
        return [
            'numbers' => ['required', 'array:'.$this->accounts->keys()->implode(',')],
            'numbers.*' => ['required', 'string', 'distinct:ignore_case', 'regex:'.self::NUMBER],
            'fees' => ['nullable', 'array:'.$this->fees->pluck('key')->implode(',')],
            'fees.*' => ['required', Rule::in(array_keys(self::DESTINATIONS))],
        ];
    }

    public static function messages(): array
    {
        return [
            'numbers.*.distinct' => 'Two accounts have the same number. Give each account its own number.',
            'numbers.*.required' => 'Every account needs a number.',
            'numbers.*.regex' => 'An account number can only have letters, numbers, / . and -, up to 20 characters.',
        ];
    }

    /** Keeps numbers of accounts that are hidden now, for example a fee that goes to a liability. */
    public static function save(string $managerId, array $data): void
    {
        $setting = Setting::firstOrNew(['user_id' => $managerId, 'key' => self::SETTING_KEY]);
        $setting->fill(['value' => [
            'numbers' => array_replace($setting->value['numbers'] ?? [], $data['numbers']),
            'fees' => array_replace($setting->value['fees'] ?? [], $data['fees'] ?? []),
        ], 'is_active' => true])->save();
    }
}
