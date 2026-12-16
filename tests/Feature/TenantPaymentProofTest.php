<?php

namespace Tests\Feature;

use App\Http\Requests\Payment\UploadPaymentReceiptRequest;
use App\Models\{Invoice, Payment, User};
use App\Services\PaymentService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Blade, DB, Gate, Schema, Storage, Validator};
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Tenant uploads a payment proof on My Invoices; the landlord confirms it by recording the payment, or rejects it. */
class TenantPaymentProofTest extends TestCase
{
    /** Route binding only finds invoices whose id is a ULID. */
    private const INV = '01JF5ZK8Q0V3M7N2R4T6W8X9YA';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::create('users', function (Blueprint $t) { $t->string('id')->primary(); $t->string('name')->nullable(); $t->string('email')->nullable(); $t->string('role')->nullable(); $t->timestamps(); });
        Schema::create('tenants', function (Blueprint $t) { $t->string('id')->primary(); $t->string('user_id'); $t->timestamps(); });
        Schema::create('leases', function (Blueprint $t) { $t->string('id')->primary(); $t->string('tenant_id'); $t->timestamps(); });
        Schema::create('invoices', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('invoice_no'); $t->string('lease_id')->nullable(); $t->string('user_id')->nullable();
            $t->string('context')->default(Invoice::CONTEXT_TENANT); $t->string('status')->default('unpaid');
            $t->bigInteger('total_amount')->default(0); $t->bigInteger('amount_paid')->default(0); $t->bigInteger('amount_balance')->default(0);
            $t->timestamps(); $t->softDeletes();
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('invoice_id'); $t->string('submitted_by'); $t->string('receipt_path');
            $t->string('transaction_ref')->nullable(); $t->string('status')->default('pending'); $t->string('reviewed_by')->nullable();
            $t->timestamp('reviewed_at')->nullable(); $t->text('rejection_reason')->nullable(); $t->timestamps();
        });
        (require database_path('migrations/2026_12_16_000001_add_receipt_reading_to_payments.php'))->up();
        (require database_path('migrations/2026_06_21_233437_create_audit_logs_table.php'))->up();
        foreach (['tenant' => 'tenant', 'other' => 'tenant', 'landlord' => 'ownerAdmin'] as $id => $role) {
            DB::table('users')->insert(['id' => $id, 'name' => $id, 'email' => $id.'@test.test', 'role' => $role]);
        }
        DB::table('tenants')->insert([['id' => 't', 'user_id' => 'tenant'], ['id' => 'o', 'user_id' => 'other']]);
        DB::table('leases')->insert([['id' => 'lease', 'tenant_id' => 't'], ['id' => 'other-lease', 'tenant_id' => 'o']]);
        DB::table('invoices')->insert(['id' => self::INV, 'invoice_no' => 'INV-2026-0147', 'lease_id' => 'lease',
            'total_amount' => 120000, 'amount_balance' => 120000, 'created_at' => now(), 'updated_at' => now()]);
        Storage::fake('local');
    }

    private function submit(string $user = 'tenant', string $invoice = self::INV): Payment
    {
        return app(PaymentService::class)->submitReceipt(Invoice::findOrFail($invoice), User::findOrFail($user),
            ['attachment' => UploadedFile::fake()->image('receipt.jpg')]);
    }

    private function proofHtml(string $invoice = self::INV): string
    {
        return Blade::render('<x-tenant.payment-proof :invoice="$invoice" />', ['invoice' => Invoice::with('payments')->findOrFail($invoice)]);
    }

    public function test_a_tenant_uploads_proof_for_their_own_invoice_and_it_waits_for_review(): void
    {
        $this->assertStringContainsString('Upload payment proof', $this->proofHtml());
        $payment = $this->submit();
        $this->assertSame([self::INV, 'tenant', 'pending'], [$payment->invoice_id, $payment->submitted_by, $payment->status]);
        Storage::disk('local')->assertExists($payment->receipt_path);
        $html = $this->proofHtml();
        $this->assertStringContainsString('Pending review', $html);
        $this->assertStringContainsString(route('admin.payments.view-receipt', $payment), $html);
        $this->assertStringNotContainsString('Upload payment proof', $html);
    }

    public function test_the_upload_window_asks_only_for_the_receipt_file(): void
    {
        $html = Blade::render('<x-tenant.upload-proof-modal />');
        $this->assertStringContainsString('name="attachment"', $html);
        $this->assertStringContainsString('enctype="multipart/form-data"', $html);
        $this->assertStringContainsString('Submit receipt', $html);
        $this->assertSame(1, preg_match_all('/<(?:input|textarea|select)\b(?![^>]*type="hidden")/', $html), 'Only the file input is asked for.');
    }

    public function test_another_tenant_cannot_upload_proof_for_the_invoice(): void
    {
        try {
            $this->submit('other');
            $this->fail('Another tenant uploaded a proof.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertSame(0, Payment::count());
    }

    public function test_a_second_proof_is_refused_while_one_waits_and_for_paid_or_void_invoices(): void
    {
        $this->submit();
        try { $this->submit(); $this->fail('A second proof was accepted.'); }
        catch (ValidationException $e) { $this->assertStringContainsString('already waiting', $e->getMessage()); }

        DB::table('invoices')->insert(['id' => 'paid', 'invoice_no' => 'P', 'lease_id' => 'lease', 'status' => 'paid', 'amount_balance' => 0]);
        DB::table('invoices')->insert(['id' => 'void', 'invoice_no' => 'V', 'lease_id' => 'lease', 'status' => Invoice::STATUS_VOID, 'amount_balance' => 100]);
        foreach (['paid', 'void'] as $invoice) {
            try { $this->submit('tenant', $invoice); $this->fail("A proof was accepted for a $invoice invoice."); }
            catch (ValidationException $e) { $this->assertStringContainsString('already paid or void', $e->getMessage()); }
            $this->assertStringNotContainsString('Upload', $this->proofHtml($invoice));
        }
        $this->assertSame(1, Payment::count());
    }

    public function test_a_rejected_proof_shows_the_reason_and_the_tenant_can_upload_again(): void
    {
        $payment = $this->submit();
        app(PaymentService::class)->reject($payment, User::find('landlord'), 'The receipt shows RM 1,000.00, less than the balance.');
        $payment->refresh();
        $this->assertSame(['rejected', 'landlord'], [$payment->status, $payment->reviewed_by]);
        $this->assertNotNull($payment->reviewed_at);
        $html = $this->proofHtml();
        $this->assertStringContainsString('Rejected', $html);
        $this->assertStringContainsString('The receipt shows RM 1,000.00, less than the balance.', $html);
        $this->assertStringContainsString('Upload again', $html);

        usleep(2000);
        $this->assertSame('pending', $this->submit()->status);
        $this->assertSame(2, Payment::count());
    }

    public function test_recording_the_payment_confirms_the_waiting_proof(): void
    {
        $payment = $this->submit();
        DB::table('invoices')->where('id', self::INV)->update(['status' => 'paid', 'amount_paid' => 120000, 'amount_balance' => 0]);
        app(PaymentService::class)->approvePending(Invoice::find(self::INV), User::find('landlord'));
        $payment->refresh();
        $this->assertSame(['approved', 'landlord'], [$payment->status, $payment->reviewed_by]);
        $html = $this->proofHtml();
        $this->assertStringContainsString('Confirmed', $html);
        $this->assertStringNotContainsString('Upload', $html);
    }

    public function test_a_phone_photo_of_four_megabytes_is_accepted_and_six_is_not(): void
    {
        $request = new UploadPaymentReceiptRequest();
        $check = fn (UploadedFile $file) => Validator::make(['attachment' => $file], $request->rules(), $request->messages());
        $this->assertTrue($check(UploadedFile::fake()->create('photo.jpg', 4096, 'image/jpeg'))->passes());
        $this->assertTrue($check(UploadedFile::fake()->create('receipt.pdf', 300, 'application/pdf'))->passes());
        $tooBig = $check(UploadedFile::fake()->create('photo.jpg', 6144, 'image/jpeg'));
        $this->assertSame('The receipt must be 5 MB or less.', $tooBig->errors()->first('attachment'));
        $this->assertFalse($check(UploadedFile::fake()->create('notes.docx', 10))->passes());
    }

    public function test_the_upload_and_reject_routes_let_in_only_the_right_people(): void
    {
        $this->withoutVite();
        $this->withoutMiddleware(\Illuminate\Auth\Middleware\EnsureEmailIsVerified::class);
        $file = fn () => ['attachment' => UploadedFile::fake()->image('receipt.jpg')];
        $this->actingAs(User::find('other'))->post(route('admin.payments.store', self::INV), $file(), ['Accept' => 'application/json'])->assertForbidden();
        $this->actingAs(User::find('tenant'))->from('/x')->post(route('admin.payments.store', self::INV), $file())
            ->assertRedirect('/x')->assertSessionHas('success');
        $this->actingAs(User::find('tenant'))->from('/x')->post(route('admin.payments.store', self::INV), $file())
            ->assertRedirect('/x')->assertSessionHasErrors('attachment');

        // A tenant cannot reject; the landlord must give a reason.
        $reject = route('admin.invoices.reject-payment', self::INV);
        $this->actingAs(User::find('tenant'))->postJson($reject, ['reason' => 'No'])->assertForbidden();
        Gate::define('super-admin', fn (User $user) => $user->id === 'landlord');
        $this->actingAs(User::find('landlord'))->postJson($reject, [])->assertStatus(422);
        $this->actingAs(User::find('landlord'))->postJson($reject, ['reason' => 'Wrong amount'])->assertOk()->assertJson(['success' => true, 'lease_id' => 'lease']);
        $this->assertSame(['rejected', 'Wrong amount'], [Payment::first()->status, Payment::first()->rejection_reason]);
        // Nothing is left waiting, so a second reject has nothing to act on.
        $this->actingAs(User::find('landlord'))->postJson($reject, ['reason' => 'Again'])->assertStatus(422)->assertJson(['success' => false]);
    }
}
