<?php

namespace Tests\Feature;

use App\Http\Controllers\TrialBalanceController;
use App\Models\{Invoice, Property, TrialBalanceCheck, Unit, User};
use App\Services\InvoiceService;
use App\Services\TrialBalance\{ChartOfAccounts, DailyChecks, LedgerLines, TrialBalanceReport};
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TrialBalanceTest extends TestCase
{
    private const DAY = '2026-12-20';
    private const PROPERTY = '01kd0000000000000000000001';
    private const OTHER_PROPERTY = '01kd0000000000000000000002';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $money = ['invoices' => ['total_amount', 'amount_paid', 'amount_balance'], 'transactions' => ['amount_paid', 'amount_applied', 'amount_excess'],
            'invoice_items' => ['amount'], 'wallet_transactions' => ['amount'], 'wallets' => ['balance'], 'refund_disbursements' => ['amount_cents'],
            'refunds' => ['deposit_collected_cents', 'wallet_refund_cents', 'gross_amount_cents', 'auto_deduction_cents', 'manual_deduction_cents', 'deduction_amount_cents', 'net_amount_cents']];
        foreach ([
            'users' => ['name', 'role', 'email', 'created_by', 'owner_id', 'account_permissions'], 'tenants' => ['user_id', 'created_by'],
            'properties' => ['name', 'owner_id', 'created_by'], 'units' => ['property_id', 'owner_id', 'unit_no'], 'rooms' => ['unit_id'], 'owners' => ['user_id', 'agent_id'],
            'leases' => ['tenant_id', 'leasable_type', 'leasable_id', 'parent_lease_id'],
            'invoices' => ['parent_id', 'lease_id', 'user_id', 'context', 'type', 'billable_type', 'billable_id', 'invoice_no', 'document_template_id', 'period', 'due_date', 'status', 'remarks', 'voided_at'],
            'invoice_items' => ['invoice_id', 'fee_type_id', 'lease_charge_id', 'description'], 'fee_types' => ['user_id', 'name', 'category'],
            'document_templates' => ['user_id', 'category', 'status', 'title', 'html_template'], 'document_sequences' => ['user_id', 'category', 'sequence'],
            'transactions' => ['invoice_id', 'payment_method', 'transaction_ref', 'receipt_no', 'document_template_id', 'payment_date', 'approved_by'],
            'wallets' => ['user_id', 'reserved_refund_id'], 'wallet_transactions' => ['wallet_id', 'type', 'reference_id', 'remarks', 'payment_method', 'payment_date'],
            'refunds' => ['refund_number', 'lease_id', 'status', 'approved_by', 'approved_at'], 'refund_items' => ['refund_id', 'invoice_id'],
            'refund_disbursements' => ['refund_id', 'method', 'status', 'processed_at'], 'payments' => ['invoice_id', 'status'],
            'trial_balance_checks' => ['user_id', 'day', 'cash_counted', 'cash_recorded', 'bank_counted', 'bank_recorded', 'figures', 'remarks', 'checked_by', 'checked_at'],
        ] as $table => $columns) {
            Schema::create($table, function (Blueprint $t) use ($table, $columns, $money) {
                $t->string('id')->primary(); $t->timestamps();
                foreach ($columns as $column) $t->text($column)->nullable();
                foreach ($money[$table] ?? [] as $column) $t->bigInteger($column)->default(0);
                if (in_array($table, ['invoices', 'transactions'])) $t->softDeletes();
                if ($table === 'leases') $t->boolean('is_pending_renewal')->default(false);
                if ($table === 'fee_types') { $t->boolean('is_system')->default(true); $t->boolean('is_active')->default(true); }
            });
        }
        Schema::create('settings', function (Blueprint $t) {
            $t->id(); $t->string('user_id'); $t->string('key'); $t->text('value'); $t->boolean('is_active'); $t->timestamps();
        });
        Carbon::setTestNow(self::DAY.' 12:00:00');

        $all = json_encode(['trial balance.tab', 'trial balance.mark day as checked', 'trial balance.manage accounts']);
        DB::table('users')->insert([
            ['id' => 'admin', 'role' => 'ownerAdmin', 'name' => 'Manager', 'email' => 'a@test.test', 'created_by' => null, 'account_permissions' => $all],
            ['id' => 'other', 'role' => 'ownerAdmin', 'name' => 'Other', 'email' => 'b@test.test', 'created_by' => null, 'account_permissions' => json_encode(['trial balance.tab'])],
            ['id' => 'tenant', 'role' => 'tenant', 'name' => 'Tina', 'email' => 'c@test.test', 'created_by' => 'admin', 'account_permissions' => null],
            ['id' => 'owner', 'role' => 'owner', 'name' => 'Olivia', 'email' => 'd@test.test', 'created_by' => 'admin', 'account_permissions' => null],
            ['id' => 'other-tenant', 'role' => 'tenant', 'name' => 'Stranger', 'email' => 'e@test.test', 'created_by' => 'other', 'account_permissions' => null],
        ]);
        DB::table('tenants')->insert([['id' => 'tenant-record', 'user_id' => 'tenant', 'created_by' => 'admin'], ['id' => 'other-record', 'user_id' => 'other-tenant', 'created_by' => 'other']]);
        DB::table('properties')->insert([['id' => self::PROPERTY, 'name' => 'Awana', 'owner_id' => 'admin', 'created_by' => 'admin'], ['id' => self::OTHER_PROPERTY, 'name' => 'Elsewhere', 'owner_id' => 'other', 'created_by' => 'other']]);
        DB::table('units')->insert(['id' => 'unit', 'property_id' => self::PROPERTY, 'owner_id' => 'owner', 'unit_no' => '17-D-14']);
        DB::table('leases')->insert([
            ['id' => 'lease', 'tenant_id' => 'tenant-record', 'leasable_type' => Property::class, 'leasable_id' => self::PROPERTY],
            ['id' => 'other-lease', 'tenant_id' => 'other-record', 'leasable_type' => Property::class, 'leasable_id' => self::OTHER_PROPERTY],
        ]);
        DB::table('document_templates')->insert([
            ['id' => 'invoice-template', 'user_id' => 'admin', 'category' => 'invoice', 'status' => 'active'],
            ['id' => 'receipt-template', 'user_id' => 'admin', 'category' => 'receipt', 'status' => 'active'],
        ]);
        foreach (['rent' => ['Rental', 'rent'], 'deposit' => ['Security Deposit', 'deposit'], 'fund' => ['Sinking Fund', 'management']] as $id => [$name, $category]) {
            DB::table('fee_types')->insert(['id' => $id, 'name' => $name, 'category' => $category]);
        }
        DB::table('settings')->insert(['user_id' => 'admin', 'key' => 'processing_fee_config', 'value' => json_encode(config('settings.processing_fee_config')), 'is_active' => false]);
        $this->actingAs(User::find('admin'));
    }

    protected function tearDown(): void { Carbon::setTestNow(); parent::tearDown(); }

    /** @param array<string, int> $items fee type => cents */
    private function invoice(string $id, array $items, array $extra = []): Invoice
    {
        $total = array_sum($items);
        DB::table('invoices')->insert(array_replace([
            'id' => $id, 'lease_id' => 'lease', 'context' => 'tenant', 'type' => 'rent', 'invoice_no' => 'INV-'.$id, 'document_template_id' => 'invoice-template',
            'period' => '2026-12-01', 'due_date' => '2026-12-31', 'total_amount' => $total, 'amount_paid' => 0, 'amount_balance' => $total,
            'status' => 'unpaid', 'created_at' => self::DAY.' 09:00:00', 'updated_at' => self::DAY.' 09:00:00',
        ], $extra));
        foreach ($items as $fee => $cents) DB::table('invoice_items')->insert(['id' => "$id-$fee", 'invoice_id' => $id, 'fee_type_id' => $fee, 'amount' => $cents]);

        return Invoice::findOrFail($id);
    }

    private function pay(string $id, float $amount, array $extra = []): void
    {
        Model::withoutEvents(fn () => app(InvoiceService::class)->recordPayment(Invoice::find($id), array_replace([
            'amount_paid' => $amount, 'payment_method' => 'Cash', 'payment_date' => self::DAY, 'transaction_ref' => null], $extra)));
    }

    private function report(string $day = self::DAY, ?Property $property = null, string $manager = 'admin'): array
    {
        $report = app(TrialBalanceReport::class)->build(User::find($manager), Carbon::parse($day), $property);
        $this->assertTrue($report['balanced'], 'Debit and credit must always be equal.');

        return $report;
    }

    /** Accounts with a figure, as [opening, debit, credit, closing]. */
    private function figures(array $report): array
    {
        return $report['accounts']->map(fn ($a) => [$a['opening'], $a['debit'], $a['credit'], $a['closing']])
            ->filter(fn ($a) => array_filter($a))->all();
    }

    public function test_invoices_and_payments_land_in_the_right_accounts(): void
    {
        $this->invoice('lease-bill', ['rent' => 100000, 'deposit' => 50000]);
        $this->invoice('owner-bill', ['fund' => 4500], ['lease_id' => null, 'user_id' => 'owner', 'context' => 'owner', 'type' => 'manual', 'billable_type' => Unit::class, 'billable_id' => 'unit']);
        $this->invoice('package', ['rent' => 59900], ['lease_id' => null, 'user_id' => 'admin', 'context' => 'subscription']);
        $this->pay('lease-bill', 1000);
        $this->pay('owner-bill', 45, ['payment_method' => 'Bank Transfer', 'transaction_ref' => 'T1']);

        $report = $this->report();
        $this->assertEquals([
            LedgerLines::CASH => [0, 100000, 0, 100000],
            LedgerLines::BANK => [0, 4500, 0, 4500],
            LedgerLines::RECEIVABLE_OWNERS => [0, 4500, 4500, 0],
            LedgerLines::RECEIVABLE_TENANTS => [0, 150000, 100000, 50000],
            LedgerLines::DEPOSITS => [0, 0, 50000, -50000],
            'fee:rent' => [0, 0, 100000, -100000],
            'fee:fund' => [0, 0, 4500, -4500],
        ], $this->figures($report));
        $this->assertSame(['cash_in' => 100000, 'bank_in' => 4500, 'raised' => 154500, 'raised_count' => 2, 'voided' => 0, 'voided_count' => 0, 'paid_out' => 0, 'to_collect' => 50000], $report['summary']);

        // The next day opens with yesterday's closing.
        $next = $this->figures($this->report('2026-12-21'));
        $this->assertSame([100000, 0, 0, 100000], $next[LedgerLines::CASH]);
        $this->assertSame([], $this->figures($this->report('2026-12-19')));
    }

    public function test_overpayment_and_wallet_use_keep_the_real_money_right(): void
    {
        $this->invoice('first', ['rent' => 10000]);
        $this->pay('first', 130);
        $report = $this->report();
        $this->assertSame([0, 13000, 0, 13000], $this->figures($report)[LedgerLines::CASH]);
        $this->assertSame([0, 0, 3000, -3000], $this->figures($report)[LedgerLines::WALLET]);

        // RM 100 paid as RM 30 from the wallet and RM 70 by bank transfer.
        Carbon::setTestNow('2026-12-21 10:00:00');
        $this->invoice('second', ['rent' => 10000], ['created_at' => '2026-12-21 09:00:00']);
        $this->pay('second', 70, ['payment_method' => 'Bank Transfer', 'transaction_ref' => 'T2', 'payment_date' => '2026-12-21', 'wallet_amount' => 30, 'use_wallet' => true]);
        $this->assertSame(0, (int) DB::table('wallets')->where('user_id', 'tenant')->value('balance'), 'The fixture must really use the wallet.');
        $report = $this->report('2026-12-21');
        $this->assertSame(7000, $report['summary']['bank_in']);
        $this->assertSame([0, 7000, 0, 7000], $this->figures($report)[LedgerLines::BANK]);
        $this->assertSame(0, $report['accounts'][LedgerLines::WALLET]['closing']);
        $this->assertSame(0, $report['accounts'][LedgerLines::RECEIVABLE_TENANTS]['closing']);
        $this->assertSame(0, $report['difference']);
    }

    public function test_a_void_is_reversed_on_the_day_it_was_voided(): void
    {
        $invoice = $this->invoice('wrong', ['rent' => 1700]);
        $this->pay('wrong', 288);
        Carbon::setTestNow('2026-12-22 10:00:00');
        Model::withoutEvents(fn () => app(InvoiceService::class)->voidInvoice($invoice->fresh(), 'Typed wrong'));

        $this->assertSame(28800, $this->report()['summary']['cash_in']); // the day itself keeps its history
        $report = $this->report('2026-12-22');
        $figures = $this->figures($report);
        $this->assertSame(28800, $figures[LedgerLines::CASH][3]);
        $this->assertSame(-28800, $figures[LedgerLines::WALLET][3]);
        $this->assertArrayNotHasKey(LedgerLines::DIFFERENCE, $figures);
        $this->assertSame([-1700, 1700, 0, 0], $figures['fee:rent']);
        $this->assertSame(0, $report['accounts'][LedgerLines::RECEIVABLE_TENANTS]['closing']);
        $this->assertSame([1700, 1], [$report['summary']['voided'], $report['summary']['voided_count']]);
        $checks = collect(app(DailyChecks::class)->run(User::find('admin'), Carbon::parse('2026-12-22')))->keyBy('title');
        $this->assertSame('Typed wrong', $checks['Invoices voided on this day']['rows'][0]['detail']);
    }

    public function test_a_wrong_payment_corrected_on_void_leaves_only_the_real_money(): void
    {
        $invoice = $this->invoice('wrong', ['rent' => 1700]);
        $this->pay('wrong', 288);
        Carbon::setTestNow('2026-12-22 10:00:00');
        Model::withoutEvents(fn () => app(InvoiceService::class)->voidInvoice($invoice->fresh(), 'Typed wrong', 1700));

        $this->assertSame(28800, $this->report()['summary']['cash_in']); // the day itself keeps its history
        $report = $this->report('2026-12-22');
        $figures = $this->figures($report);
        $this->assertSame(1700, $figures[LedgerLines::CASH][3]);
        $this->assertSame(-1700, $figures[LedgerLines::WALLET][3]);
        $this->assertArrayNotHasKey(LedgerLines::DIFFERENCE, $figures);
        $this->assertSame(0, $report['accounts'][LedgerLines::RECEIVABLE_TENANTS]['closing']);
    }

    public function test_checkout_refund_gives_back_the_deposit_and_keeps_the_deductions(): void
    {
        $this->invoice('deposit-bill', ['deposit' => 50000]);
        $this->pay('deposit-bill', 500);
        $this->invoice('last-rent', ['rent' => 10000]);
        // RM 500 deposit: RM 100 settles the last rent, RM 50 is kept for repairs, RM 350 is paid out.
        DB::table('transactions')->insert(['id' => 'settle', 'invoice_id' => 'last-rent', 'payment_method' => 'deposit', 'amount_paid' => 10000, 'amount_applied' => 10000, 'payment_date' => self::DAY, 'created_at' => self::DAY.' 10:00:00']);
        DB::table('refunds')->insert(['id' => 'refund', 'refund_number' => 'REF-1', 'lease_id' => 'lease', 'status' => 'paid', 'deposit_collected_cents' => 50000, 'gross_amount_cents' => 50000,
            'auto_deduction_cents' => 10000, 'manual_deduction_cents' => 5000, 'deduction_amount_cents' => 15000, 'net_amount_cents' => 35000]);
        DB::table('refund_disbursements')->insert(['id' => 'paid-out', 'refund_id' => 'refund', 'method' => 'Bank Transfer', 'status' => 'successful', 'amount_cents' => 35000, 'processed_at' => self::DAY.' 11:00:00']);

        $report = $this->report();
        $figures = $this->figures($report);
        $this->assertSame([0, 0, 35000, -35000], $figures[LedgerLines::BANK]);
        $this->assertSame(0, $figures[LedgerLines::DEPOSITS][3]);
        $this->assertSame([0, 0, 5000, -5000], $figures[LedgerLines::DEDUCTIONS]);
        $this->assertArrayNotHasKey(LedgerLines::DIFFERENCE, $figures);
        $this->assertSame(35000, $report['summary']['paid_out']);
        $this->assertSame('REF-1', app(TrialBalanceReport::class)->entries(User::find('admin'), Carbon::parse(self::DAY), LedgerLines::BANK)[0]['document']);
    }

    public function test_records_that_do_not_fit_are_shown_and_not_hidden(): void
    {
        $this->invoice('broken', ['rent' => 9000], ['total_amount' => 10000, 'amount_paid' => 4000]);
        $report = $this->report();
        $this->assertSame(-1000, $report['difference']);
        $checks = collect(app(DailyChecks::class)->run(User::find('admin'), Carbon::parse(self::DAY)))->keyBy('title');
        $this->assertSame(1, $checks['Invoices that do not match their receipts']['count']);
    }

    public function test_daily_checks_find_repeated_references_late_entries_and_wrong_wallets(): void
    {
        foreach (['one', 'two', 'three'] as $id) $this->invoice($id, ['rent' => 1000]);
        $this->pay('one', 10, ['payment_method' => 'Bank Transfer', 'transaction_ref' => 'SAME']);
        $this->pay('two', 10, ['payment_method' => 'Bank Transfer', 'transaction_ref' => 'SAME']);
        $run = fn () => collect(app(DailyChecks::class)->run(User::find('admin'), Carbon::parse(self::DAY)))->pluck('count', 'title');
        $this->assertSame(0, $run()['Same bank reference on different payments'], 'One transfer may pay two invoices.');

        $this->pay('three', 15, ['payment_method' => 'Bank Transfer', 'transaction_ref' => 'SAME', 'payment_date' => '2026-12-18']);
        $counts = $run();
        $this->assertSame(1, $counts['Same bank reference on different payments']);
        $this->assertSame(1, $counts['Payments entered on a different day']);
        $this->assertSame(0, $counts['Wallets that do not match their history']);
        DB::table('wallets')->where('user_id', 'tenant')->update(['balance' => 900]);
        DB::table('payments')->insert(['id' => 'proof', 'invoice_id' => 'one', 'status' => 'pending']);
        $counts = $run();
        $this->assertSame(1, $counts['Wallets that do not match their history']);
        $this->assertSame(1, $counts['Payment proofs waiting for approval']);
    }

    public function test_every_account_can_be_opened_and_adds_up_to_its_figures(): void
    {
        $this->invoice('a', ['rent' => 10000, 'deposit' => 5000, 'fund' => 700]);
        $this->pay('a', 200);
        DB::table('invoice_items')->insert(['id' => 'no-fee', 'invoice_id' => 'a', 'amount' => 300]);
        DB::table('invoices')->where('id', 'a')->update(['total_amount' => 16000]);
        $service = app(TrialBalanceReport::class);
        foreach ($this->report()['accounts'] as $key => $account) {
            $entries = $service->entries(User::find('admin'), Carbon::parse(self::DAY), $key);
            $this->assertSame([$account['debit'], $account['credit']], [$entries->sum('debit'), $entries->sum('credit')], $key);
        }
        $this->assertSame('Property Awana', $service->entries(User::find('admin'), Carbon::parse(self::DAY), LedgerLines::CASH)[0]['place']);
    }

    public function test_one_company_never_sees_the_money_of_another(): void
    {
        $this->invoice('mine', ['rent' => 1000]);
        $this->invoice('theirs', ['rent' => 7777], ['lease_id' => 'other-lease']);
        $this->assertSame(1000, $this->report()['summary']['raised']);
        $this->assertSame(7777, $this->report(manager: 'other')['summary']['raised']);
        $this->assertSame(1, app(TrialBalanceReport::class)->entries(User::find('admin'), Carbon::parse(self::DAY), 'fee:rent')->total());

        // Choosing the property of another company in the address bar finds nothing.
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        app(TrialBalanceController::class)->entries(new Request(['account' => 'cash', 'property_id' => self::OTHER_PROPERTY]));
    }

    public function test_property_filter_includes_its_units(): void
    {
        $this->invoice('by-lease', ['rent' => 1000]);
        $this->invoice('by-unit', ['fund' => 200], ['lease_id' => null, 'user_id' => 'owner', 'context' => 'owner', 'billable_type' => Unit::class, 'billable_id' => 'unit']);
        $this->assertSame(1200, $this->report(property: Property::find(self::PROPERTY))['summary']['raised']);
        $this->assertSame(0, $this->report(property: Property::find(self::OTHER_PROPERTY))['summary']['raised']);
    }

    public function test_only_people_with_the_permission_can_use_the_page(): void
    {
        $controller = app(TrialBalanceController::class);
        $post = fn () => $controller->markChecked(new Request(['cash_counted' => '0', 'bank_counted' => '0', 'seen' => str_repeat('a', 64)]));
        foreach (['tenant', 'owner'] as $id) {
            $this->actingAs(User::find($id));
            $this->assertSame('errors.403', $controller->index(new Request, app(DailyChecks::class))->name());
            $this->assertSame(403, $controller->entries(new Request(['account' => 'cash']))->status());
        }
        $this->actingAs(User::find('other')); // can look, but not sign off or change the accounts
        $this->assertSame('adminSide.trialBalance.index', $controller->index(new Request, app(DailyChecks::class))->name());
        $this->assertSame('You have no permission.', $post()->getSession()->get('error'));
        $this->assertSame('You have no permission.', $controller->updateAccounts(new Request)->getSession()->get('error'));
        $this->assertSame(0, TrialBalanceCheck::count());
    }

    public function test_signing_off_a_day_keeps_the_figures_and_notices_later_changes(): void
    {
        $this->invoice('a', ['rent' => 10000]);
        $this->pay('a', 60);
        $controller = app(TrialBalanceController::class);
        $page = fn () => $controller->index(new Request(['date' => self::DAY]), app(DailyChecks::class))->getData();
        $sign = fn (string $seen) => Model::withoutEvents(fn () => $controller->markChecked(new Request(['date' => self::DAY, 'cash_counted' => '59.50', 'bank_counted' => '0', 'remarks' => 'Short', 'seen' => $seen])));
        $seen = $page()['fingerprint'];
        $sign($seen);
        $check = TrialBalanceCheck::sole();
        $this->assertSame(['admin', 5950, 6000, 0], [$check->user_id, $check->cash_counted, $check->cash_recorded, $check->bank_recorded]);
        $this->assertFalse($page()['changedAfterCheck']);

        // Renumbering or moving a fee is not a change of the day.
        $chart = ChartOfAccounts::for('admin');
        Model::withoutEvents(fn () => ChartOfAccounts::save('admin', [
            'numbers' => $chart->accounts()->map(fn ($a) => $a['number'])->all(), 'fees' => ['fee:rent' => ChartOfAccounts::OWNERS_PAYABLE]]));
        $this->assertFalse($page()['changedAfterCheck']);
        $this->assertSame(-10000, $this->report()['accounts'][ChartOfAccounts::OWNERS_PAYABLE]['closing']);

        $this->pay('a', 10);
        $this->assertTrue($page()['changedAfterCheck']);
        try {
            $sign($seen);
            $this->fail('A page opened before the change must not sign the day off.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('seen', $e->errors());
        }
        $sign($page()['fingerprint']);
        $this->assertSame(7000, TrialBalanceCheck::sole()->cash_recorded);
    }

    public function test_account_numbers_must_be_different_and_known(): void
    {
        $chart = ChartOfAccounts::for('admin');
        $numbers = $chart->accounts()->map(fn ($a) => $a['number'])->all();
        $passes = fn (array $changes, array $fees = []) => validator(['numbers' => array_replace($numbers, $changes), 'fees' => $fees], $chart->rules())->passes();
        $this->assertTrue($passes(['cash' => '100-A']));
        $this->assertFalse($passes(['cash' => $numbers['bank']]));
        $this->assertFalse($passes(['cash' => '<b>']));
        $this->assertFalse($passes(['unknown' => '1']));
        $this->assertFalse($passes([], ['fee:rent' => 'cash']));
    }

    public function test_future_days_are_refused(): void
    {
        $this->expectException(ValidationException::class);
        app(TrialBalanceController::class)->index(new Request(['date' => '2026-12-21']), app(DailyChecks::class));
    }

    public function test_migration_fills_in_old_voids_and_wallet_movements(): void
    {
        $this->invoice('old', ['rent' => 1000], ['status' => 'void', 'remarks' => 'Note [VOIDED 2026-11-05 14:30] Duplicate', 'voided_at' => null]);
        DB::table('transactions')->insert([
            ['id' => 'r-cash', 'invoice_id' => 'old', 'payment_method' => 'Cash', 'payment_date' => '2026-11-01', 'created_at' => '2026-11-02 10:00:00'],
            ['id' => 'r-bank', 'invoice_id' => 'old', 'payment_method' => 'Bank Transfer', 'payment_date' => '2026-11-03', 'created_at' => '2026-11-03 10:00:00'],
        ]);
        DB::table('wallet_transactions')->insert([
            ['id' => 'extra', 'wallet_id' => 'w', 'amount' => 500, 'type' => 'overpayment_credit', 'reference_id' => 'old', 'created_at' => '2026-11-02 10:00:01'],
            ['id' => 'lost', 'wallet_id' => 'w', 'amount' => 500, 'type' => 'overpayment_credit', 'reference_id' => 'old', 'created_at' => '2026-11-09 10:00:00'],
        ]);
        (require database_path('migrations/2026_12_25_000001_add_trial_balance.php'))->up();
        $this->assertSame('2026-11-05 14:30:00', DB::table('invoices')->where('id', 'old')->value('voided_at'));
        $this->assertSame(['Cash', '2026-11-01'], array_values((array) DB::table('wallet_transactions')->where('id', 'extra')->first(['payment_method', 'payment_date'])));
        $this->assertNull(DB::table('wallet_transactions')->where('id', 'lost')->value('payment_method'));
    }
}
