<?php

namespace Tests\Feature;

use App\Models\{Invoice, Lease, LeaseCharge, User};
use App\Services\{LeaseChargeService, RecurringInvoiceService, RefundService};
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Gate, Schema};
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Lease page > Modify Lease: dates, agreement, billed deposits, rent and frequency changes, removals, locks. */
class LeaseChargeModificationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['settings.payment_config.auto_pay_from_wallet' => false]);
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Gate::before(fn () => true); // Permission checks belong to the controller, not this service.

        Schema::create('users', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('role'); $t->string('name')->nullable(); $t->timestamps();
        });
        Schema::create('settings', function (Blueprint $t) {
            $t->id(); $t->string('user_id'); $t->string('key'); $t->text('value');
            $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('leases', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('tenant_id')->default('tenant'); $t->string('parent_lease_id')->nullable();
            $t->string('leasable_type')->nullable(); $t->string('leasable_id')->nullable();
            $t->date('start_date'); $t->date('end_date')->nullable();
            $t->string('status')->default('Renew'); $t->boolean('is_current')->default(true);
            $t->boolean('is_pending_renewal')->default(false); $t->boolean('stamping_status')->default(false); $t->string('document_id')->nullable();
            foreach (['cancelled_at', 'checked_out_at', 'agreement_ended_at'] as $field) $t->date($field)->nullable();
            $t->timestamps();
        });
        Schema::create('fee_types', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('user_id'); $t->string('name'); $t->string('category')->default('rent');
            $t->boolean('is_active')->default(true); $t->boolean('is_system')->default(false); $t->timestamps();
        });
        Schema::create('lease_charges', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('lease_id'); $t->string('fee_type_id');
            $t->string('description')->default(''); $t->integer('amount')->default(120000);
            $t->string('charge_type')->default('recurring'); $t->string('frequency')->default('monthly');
            $t->boolean('is_active')->default(true); $t->integer('sort_order')->default(1);
            $t->date('next_billing_date')->nullable(); $t->date('effective_from')->nullable(); $t->date('effective_to')->nullable();
            $t->timestamps(); $t->softDeletes();
        });
        Schema::create('lease_charge_changes', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('lease_id'); $t->string('user_id')->nullable();
            $t->text('reason'); $t->json('changes'); $t->timestamps();
        });
        Schema::create('invoices', function (Blueprint $t) {
            $t->string('id')->primary();
            foreach (['lease_id', 'user_id', 'billable_type', 'billable_id', 'document_template_id', 'invoice_no', 'type', 'remarks', 'settlement_refund_id'] as $field) $t->string($field)->nullable();
            $t->date('period'); $t->date('due_date')->nullable(); $t->string('status')->default('unpaid');
            foreach (['total_amount', 'amount_paid', 'amount_balance'] as $field) $t->integer($field)->default(0);
            $t->timestamps(); $t->softDeletes();
        });
        Schema::create('invoice_items', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('invoice_id'); $t->string('lease_charge_id')->nullable();
            $t->string('fee_type_id'); $t->string('description')->default(''); $t->integer('amount')->default(0); $t->timestamps();
        });
        Schema::create('transactions', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('invoice_id');
            foreach (['amount_paid', 'amount_applied', 'amount_excess'] as $field) $t->integer($field)->default(0);
            foreach (['payment_method', 'transaction_ref', 'receipt_no', 'document_template_id', 'approved_by', 'remarks'] as $field) $t->string($field)->nullable();
            $t->date('payment_date')->nullable(); $t->timestamps();
        });
        Schema::create('transaction_allocations', function (Blueprint $t) {
            $t->id(); $t->string('invoice_item_id'); $t->integer('amount_cents');
        });
        Schema::create('refunds', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('lease_id'); $t->string('status'); $t->timestamps();
        });
        Schema::create('document_templates', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('user_id')->nullable(); $t->string('title')->nullable(); $t->string('category'); $t->string('status'); $t->timestamps(); $t->softDeletes();
        });
        Schema::create('document_sequences', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('user_id'); $t->string('category'); $t->text('sequence'); $t->timestamps();
        });

        DB::table('users')->insert(['id' => 'manager', 'role' => 'ownerAdmin', 'name' => 'Manager']);
        // Fee type categories are checked with Gate, which refuses a guest even with Gate::before.
        $this->actingAs(User::findOrFail('manager'));
        DB::table('leases')->insert([
            ['id' => 'old', 'start_date' => '2025-01-15', 'end_date' => '2026-01-14', 'status' => 'cancelled', 'is_current' => false, 'parent_lease_id' => null],
            ['id' => 'lease', 'start_date' => '2026-01-15', 'end_date' => '2027-01-14', 'status' => 'Renew', 'is_current' => true, 'parent_lease_id' => 'old'],
        ]);
        DB::table('fee_types')->insert([
            ['id' => 'rent', 'user_id' => 'manager', 'name' => 'Monthly Rental', 'category' => 'rent'],
            ['id' => 'deposit', 'user_id' => 'manager', 'name' => 'Security Deposit', 'category' => 'deposit'],
        ]);
        DB::table('lease_charges')->insert(['id' => 'rent-charge', 'lease_id' => 'lease', 'fee_type_id' => 'rent']);
        DB::table('settings')->insert(['user_id' => 'manager', 'key' => 'due_date_config',
            'value' => json_encode(['recurring_type' => 'both', 'recurring_feq' => 'after', 'recurring_feq_days' => 0, 'days' => 7])]);
        $this->travelTo(Carbon::parse('2026-12-08 10:00:00', config('app.timezone')));
    }

    private function modify(array $existing = [], array $added = [], string $reason = 'Correct keyed-in charges', array $details = []): void
    {
        Model::withoutEvents(fn () => app(LeaseChargeService::class)->modify(
            Lease::findOrFail('lease'), User::findOrFail('manager'), $details, $existing, $added, $reason));
    }

    private function billRent(string $period, int $amount = 120000, string $status = 'paid'): void
    {
        $id = 'inv-'.$period;
        DB::table('invoices')->insert(['id' => $id, 'lease_id' => 'lease', 'invoice_no' => $id, 'type' => 'rent',
            'period' => $period, 'status' => $status, 'total_amount' => $amount]);
        DB::table('invoice_items')->insert(['id' => 'item-'.$period, 'invoice_id' => $id, 'lease_charge_id' => 'rent-charge',
            'fee_type_id' => 'rent', 'amount' => $amount]);
    }

    private function deposit(): array
    {
        return ['kind' => 'deposit', 'fee_type_id' => 'deposit', 'amount' => '2400', 'description' => 'Collected before cut-off'];
    }

    public function test_added_deposit_is_billed_today_and_counts_at_checkout_once_paid(): void
    {
        $this->modify([], [$this->deposit()], 'Deposit collected before system cut-off');

        $charge = LeaseCharge::where('fee_type_id', 'deposit')->firstOrFail();
        $this->assertSame([LeaseCharge::TYPE_REFUNDABLE, 240000], [$charge->charge_type, $charge->amount]);
        $invoice = Invoice::whereHas('items', fn ($q) => $q->where('lease_charge_id', $charge->id))->firstOrFail();
        $this->assertSame([Invoice::STATUS_UNPAID, 240000], [$invoice->status, $invoice->amount_balance]);
        $this->assertSame(0, app(RefundService::class)->getDepositCollectedCents(Lease::findOrFail('lease')));

        // Staff then record the payment with the date it was really received.
        DB::table('invoices')->where('id', $invoice->id)->update(['status' => 'paid', 'amount_paid' => 240000, 'amount_balance' => 0]);
        $this->assertSame(240000, app(RefundService::class)->getDepositCollectedCents(Lease::findOrFail('lease')));

        $change = DB::table('lease_charge_changes')->first();
        $this->assertSame('Deposit collected before system cut-off', $change->reason);
        $this->assertStringContainsString($invoice->invoice_no, $change->changes);
    }

    public function test_rent_change_starts_a_new_line_and_billing_follows_effective_dates(): void
    {
        $this->billRent('2026-11-15');
        $this->modify(['rent-charge' => ['amount' => '1350', 'effective_from' => '2026-12-15']], [], 'Rent increase from December');

        $old = LeaseCharge::findOrFail('rent-charge');
        $new = LeaseCharge::where('amount', 135000)->firstOrFail();
        $this->assertSame(['2026-12-14', '2026-12-15'], [$old->effective_to->toDateString(), $new->effective_from->toDateString()]);

        $this->travelTo(Carbon::parse('2026-12-15 09:00:00', config('app.timezone')));
        $count = Model::withoutEvents(fn () => app(RecurringInvoiceService::class)->generate(
            Lease::findOrFail('lease'), User::findOrFail('manager'), true));
        $this->assertSame(1, $count);
        $this->assertSame(135000, Invoice::whereDate('period', '2026-12-15')->firstOrFail()->total_amount);
    }

    public function test_cannot_change_rent_for_a_period_already_invoiced(): void
    {
        $this->billRent('2026-12-15');
        $this->expectException(ValidationException::class);
        $this->modify(['rent-charge' => ['amount' => '1350', 'effective_from' => '2026-12-15']]);
    }

    public function test_only_never_invoiced_charges_can_be_removed(): void
    {
        DB::table('lease_charges')->insert(['id' => 'parking', 'lease_id' => 'lease', 'fee_type_id' => 'rent', 'amount' => 5000,
            'effective_from' => '2027-01-01']);
        $this->modify(['parking' => ['remove' => true]]);
        $this->assertSoftDeleted('lease_charges', ['id' => 'parking']);

        $this->billRent('2026-01-15');
        $this->expectException(ValidationException::class);
        $this->modify(['rent-charge' => ['remove' => true]]);
    }

    public function test_cancelled_or_old_terms_and_refunds_past_draft_are_locked(): void
    {
        DB::table('refunds')->insert(['id' => 'refund', 'lease_id' => 'lease', 'status' => 'pending']);
        try {
            $this->modify([], [$this->deposit()]);
            $this->fail('A pending refund must lock charges.');
        } catch (ValidationException) {
            $this->assertSame(0, LeaseCharge::where('fee_type_id', 'deposit')->count());
        }

        DB::table('refunds')->delete();
        DB::table('leases')->where('id', 'lease')->update(['is_current' => false]);
        $this->expectException(ValidationException::class);
        $this->modify([], [$this->deposit()]);
    }

    public function test_dates_change_only_while_no_live_invoice_and_not_stamped(): void
    {
        $this->modify([], [], 'Keyed-in dates were wrong', ['start_date' => '2026-02-01', 'end_date' => '2027-01-31']);
        $lease = Lease::findOrFail('lease');
        $this->assertSame(['2026-02-01', '2027-01-31'], [$lease->start_date->toDateString(), $lease->end_date->toDateString()]);

        // The start must stay after the previous term.
        try {
            $this->modify([], [], 'Wrong', ['start_date' => '2026-01-10']);
            $this->fail('Start date before the previous term ended must be rejected.');
        } catch (ValidationException) {
        }

        $this->billRent('2026-02-01');
        try {
            $this->modify([], [], 'Wrong', ['end_date' => '2027-02-28']);
            $this->fail('Dates must lock once a live invoice exists.');
        } catch (ValidationException) {
        }

        DB::table('invoices')->update(['status' => Invoice::STATUS_VOID]);
        DB::table('leases')->where('id', 'lease')->update(['stamping_status' => true]);
        $this->expectException(ValidationException::class);
        $this->modify([], [], 'Wrong', ['end_date' => '2027-02-28']);
    }

    public function test_agreement_changes_only_to_an_own_template_before_stamping(): void
    {
        DB::table('document_templates')->insert([
            ['id' => 'mine', 'user_id' => 'manager', 'title' => 'Room agreement', 'category' => 'agreement', 'status' => 'active'],
            ['id' => 'draft', 'user_id' => 'manager', 'title' => 'Draft agreement', 'category' => 'agreement', 'status' => 'draft'],
        ]);
        $this->modify([], [], 'Wrong template', ['document_id' => 'mine']);
        $this->assertSame('mine', Lease::findOrFail('lease')->document_id);

        try {
            $this->modify([], [], 'Wrong template', ['document_id' => 'draft']);
            $this->fail('Only active templates can be chosen.');
        } catch (ValidationException) {
        }

        DB::table('leases')->where('id', 'lease')->update(['stamping_status' => true]);
        $this->expectException(ValidationException::class);
        $this->modify([], [], 'Wrong template', ['document_id' => 'mine']);
    }

    public function test_frequency_change_is_in_place_before_billing_and_split_after(): void
    {
        $this->modify(['rent-charge' => ['frequency' => 'yearly']], [], 'Keyed in wrong frequency');
        $this->assertSame('yearly', LeaseCharge::findOrFail('rent-charge')->frequency);
        $this->assertSame(1, LeaseCharge::count());

        DB::table('lease_charges')->where('id', 'rent-charge')->update(['frequency' => 'monthly']);
        $this->billRent('2026-11-15');
        try {
            // Not the start of a monthly period.
            $this->modify(['rent-charge' => ['frequency' => 'weekly', 'effective_from' => '2026-12-20']]);
            $this->fail('Effective From must start a billing period.');
        } catch (ValidationException) {
        }

        $this->modify(['rent-charge' => ['amount' => '300', 'frequency' => 'weekly', 'effective_from' => '2026-12-15']], [], 'Tenant moved to weekly rent');
        $new = LeaseCharge::where('frequency', 'weekly')->firstOrFail();
        $this->assertSame([30000, '2026-12-15'], [$new->amount, $new->effective_from->toDateString()]);
        $this->assertSame('2026-12-14', LeaseCharge::findOrFail('rent-charge')->effective_to->toDateString());
    }
}
