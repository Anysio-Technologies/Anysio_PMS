<?php

namespace Tests\Feature;

use App\Enums\RefundStatus;
use App\Models\{Lease, Property, Refund, Unit, User};
use App\Services\{LeaseService, RefundService};
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Blade, DB, Gate, Schema};
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class UndoCheckoutTest extends TestCase
{
    private const RENEWED = '01kd0000000000000000000000'; // Route binding only accepts a ULID.

    private bool $allowed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        foreach ([
            'users' => ['name', 'role', 'email', 'created_by', 'owner_id'],
            'tenants' => ['user_id', 'created_by'],
            'owners' => ['user_id', 'agent_id'],
            'properties' => ['owner_id', 'created_by', 'name', 'status'],
            'units' => ['owner_id', 'property_id', 'unit_no', 'status'],
            'rooms' => ['owner_id', 'unit_id', 'room_no', 'status'],
            'leases' => ['tenant_id', 'leasable_type', 'leasable_id', 'parent_lease_id', 'status', 'refund_document_id', 'document_id', 'term_type'],
            'lease_charges' => ['lease_id', 'fee_type_id', 'description', 'charge_type', 'frequency'],
            'fee_types' => ['user_id', 'name', 'category'],
            'invoices' => ['lease_id', 'user_id', 'type', 'invoice_no', 'status', 'remarks'],
            'invoice_items' => ['invoice_id', 'fee_type_id', 'lease_charge_id', 'description'],
            'refunds' => ['lease_id', 'tenant_id', 'refund_number', 'type', 'status', 'reason', 'internal_notes', 'requested_by', 'approved_by'],
            'refund_items' => ['refund_id', 'invoice_id', 'invoice_item_id', 'lease_charge_id', 'fee_type_id', 'type', 'origin', 'description', 'qty', 'unit_amount_cents', 'amount_cents'],
            'wallets' => ['user_id', 'reserved_refund_id'],
            'audit_logs' => ['user_id', 'event', 'auditable_type', 'auditable_id', 'old_values', 'new_values', 'ip_address', 'user_agent'],
            'user_management' => ['user_id', 'package_id'],
            'ref_code_packages' => ['name'],
        ] as $table => $columns) {
            Schema::create($table, function (Blueprint $t) use ($table, $columns) {
                $t->string('id')->primary();
                foreach ($columns as $column) $t->text($column)->nullable();
                foreach (match ($table) {
                    'leases' => ['start_date', 'end_date', 'checked_out_at', 'agreement_ended_at', 'cancelled_at'],
                    'invoices' => ['period', 'due_date'], 'refunds' => ['requested_at'], default => [],
                } as $column) $t->date($column)->nullable();
                foreach (match ($table) {
                    'invoices' => ['total_amount', 'amount_paid', 'amount_balance'],
                    'lease_charges' => ['amount', 'sort_order'], 'invoice_items' => ['amount'],
                    'refunds' => ['deposit_collected_cents', 'wallet_refund_cents', 'gross_amount_cents', 'auto_deduction_cents',
                        'manual_deduction_cents', 'deduction_amount_cents', 'net_amount_cents'],
                    'wallets' => ['balance'], 'user_management' => ['extra_lease'], 'ref_code_packages' => ['base_lease'], default => [],
                } as $column) $t->bigInteger($column)->default(0);
                if ($table === 'leases') { $t->boolean('is_current')->default(true); $t->boolean('is_pending_renewal')->default(false); }
                $t->timestamps(); $t->softDeletes();
            });
        }
        Schema::create('transaction_allocations', function (Blueprint $t) {
            $t->id(); $t->string('invoice_item_id'); $t->integer('amount_cents');
        });

        DB::table('users')->insert([
            ['id' => 'manager', 'role' => 'ownerAdmin', 'name' => 'Manager'],
            ['id' => 'stranger', 'role' => 'ownerAdmin', 'name' => 'Stranger'],
        ]);
        DB::table('ref_code_packages')->insert(['id' => 'package', 'name' => 'Basic', 'base_lease' => 2]);
        DB::table('user_management')->insert(['id' => 'um', 'user_id' => 'manager', 'package_id' => 'package']);
        DB::table('tenants')->insert(['id' => 'tenant', 'created_by' => 'manager']);
        DB::table('properties')->insert(['id' => 'property', 'owner_id' => 'manager', 'status' => 'Occupied']);
        DB::table('units')->insert([
            ['id' => 'unit', 'property_id' => 'property', 'owner_id' => 'manager', 'status' => 'Occupied'],
            ['id' => 'other-unit', 'property_id' => 'property', 'owner_id' => 'manager', 'status' => 'Occupied'],
        ]);
        DB::table('rooms')->insert(['id' => 'room', 'unit_id' => 'unit', 'owner_id' => 'manager', 'status' => 'Occupied']);
        $this->lease('first', ['status' => 'End', 'is_current' => false, 'start_date' => '2025-11-01', 'end_date' => '2026-10-31']);
        $this->lease(self::RENEWED, ['parent_lease_id' => 'first']);
        DB::table('lease_charges')->insert(['id' => 'charge', 'lease_id' => self::RENEWED, 'fee_type_id' => 'rent', 'charge_type' => 'recurring', 'amount' => 100000]);

        Gate::swap(new \Illuminate\Auth\Access\Gate(app(), fn () => auth()->user()));
        Gate::before(fn ($user, $ability) => $this->allowed && $ability === 'leases.check out lease');
        $this->actingAs(User::findOrFail('manager'));
        $this->travelTo(Carbon::parse('2026-12-21 10:00:00', config('app.timezone')));
    }

    private function lease(string $id, array $values = []): void
    {
        DB::table('leases')->insert($values + ['id' => $id, 'tenant_id' => 'tenant', 'leasable_type' => Unit::class, 'leasable_id' => 'unit',
            'parent_lease_id' => null, 'status' => 'Renew', 'is_current' => true, 'start_date' => '2026-11-01', 'end_date' => '2027-10-31']);
    }

    /** Checks out exactly as Save as Draft does. */
    private function checkOut(string $id = self::RENEWED): Refund
    {
        return app(RefundService::class)->saveAsDraft(Lease::findOrFail($id), ['checked_out_at' => '2026-12-20', 'refund_document_id' => 'template'], []);
    }

    private function undo(string $id = self::RENEWED): Lease
    {
        return app(LeaseService::class)->undoCheckout(Lease::findOrFail($id), 'Clicked by mistake', User::findOrFail('manager'));
    }

    private function assertRefused(string $message, string $id = self::RENEWED): void
    {
        try {
            $this->undo($id);
            $this->fail('The check-out should not be undone.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
        $this->assertSame('Check Out', Lease::findOrFail($id)->status);
    }

    public function test_renewed_lease_goes_back_to_renew_and_keeps_its_invoices(): void
    {
        DB::table('invoices')->insert(['id' => 'tnb', 'lease_id' => self::RENEWED, 'type' => 'checkout', 'invoice_no' => 'INV-1',
            'status' => 'unpaid', 'total_amount' => 5000, 'amount_balance' => 5000]);
        $refund = $this->checkOut();
        $this->assertSame('Check Out', Lease::findOrFail(self::RENEWED)->status);

        $this->undo();

        $lease = Lease::findOrFail(self::RENEWED);
        $this->assertSame(['Renew', true, null, null], [$lease->status, $lease->is_current, $lease->checked_out_at, $lease->refund_document_id]);
        $this->assertSame('2027-10-31', $lease->end_date->toDateString());
        $this->assertSame(RefundStatus::CANCELLED, $refund->fresh()->status);
        $this->assertStringContainsString('Clicked by mistake', $refund->fresh()->internal_notes);
        $this->assertStringContainsString('Clicked by mistake', DB::table('audit_logs')->where('event', 'checkout_undone')->value('new_values'));
        $this->assertSame('unpaid', DB::table('invoices')->value('status'));
        $this->assertNull($lease->latestRefund);
    }

    public function test_first_term_goes_back_to_new_and_an_expired_one_to_end(): void
    {
        DB::table('leases')->where('id', self::RENEWED)->update(['parent_lease_id' => null]);
        $this->checkOut();
        $this->assertSame('New', $this->undo()->status);

        DB::table('leases')->where('id', self::RENEWED)->update(['end_date' => '2026-12-20']);
        $this->checkOut();
        $this->assertSame('End', $this->undo()->status);

        // The last day of a term still counts as running.
        DB::table('leases')->where('id', self::RENEWED)->update(['end_date' => '2026-12-21', 'parent_lease_id' => 'first']);
        $this->checkOut();
        $this->assertSame('Renew', $this->undo()->status);
    }

    public function test_place_is_occupied_again_when_it_was_changed_after_the_check_out(): void
    {
        $this->checkOut();
        DB::table('units')->where('id', 'unit')->update(['status' => 'Vacant']);
        $this->undo();
        $this->assertSame('occupied', strtolower(DB::table('units')->where('id', 'unit')->value('status')));
    }

    public function test_checking_out_again_starts_a_new_draft_refund(): void
    {
        $old = $this->checkOut();
        $this->undo();
        $new = $this->checkOut();

        $this->assertNotSame($old->id, $new->id);
        $this->assertNotSame($old->refund_number, $new->refund_number);
        $this->assertSame(RefundStatus::DRAFT, $new->status);
        $this->assertSame($new->id, Lease::findOrFail(self::RENEWED)->latestRefund->id);
        $this->assertSame(RefundStatus::CANCELLED, $old->fresh()->status);
    }

    public function test_refund_past_draft_blocks_the_undo(): void
    {
        $refund = $this->checkOut();
        foreach (['pending' => 'Return it to Draft first', 'approved' => 'Revoke the approval first', 'processing' => 'current refund stage',
            'paid' => 'already paid'] as $status => $message) {
            DB::table('refunds')->where('id', $refund->id)->update(['status' => $status]);
            $this->assertFalse(Lease::findOrFail(self::RENEWED)->canUndoCheckout());
            $this->assertRefused($message);
        }
    }

    public function test_relet_place_blocks_the_undo_including_a_room_inside_it(): void
    {
        $this->checkOut();
        foreach ([[Unit::class, 'unit'], [\App\Models\Room::class, 'room'], [Property::class, 'property']] as [$type, $placeId]) {
            $this->lease('relet', ['leasable_type' => $type, 'leasable_id' => $placeId, 'status' => 'New']);
            $this->assertRefused('already has another current lease');
            DB::table('leases')->where('id', 'relet')->delete();
        }
        // A neighbouring unit does not matter.
        $this->lease('neighbour', ['leasable_id' => 'other-unit', 'status' => 'New']);
        $this->assertSame('Renew', $this->undo()->status);
    }

    public function test_full_package_later_term_and_old_style_rows_block_the_undo(): void
    {
        $this->checkOut();
        foreach (['a', 'b'] as $id) $this->lease($id, ['leasable_id' => 'other-unit', 'status' => 'New']);
        $this->assertRefused('Limit Reached');
        DB::table('leases')->whereIn('id', ['a', 'b'])->delete();

        $this->lease('later', ['parent_lease_id' => self::RENEWED, 'is_current' => false]);
        $this->assertRefused('later term');
        DB::table('leases')->where('id', 'later')->delete();

        DB::table('lease_charges')->delete();
        DB::table('leases')->where('id', self::RENEWED)->update(['start_date' => '2025-11-01']);
        $this->assertRefused('older type of check-out');
    }

    public function test_route_needs_the_check_out_permission_a_reason_and_the_right_account(): void
    {
        $this->checkOut();
        $this->withoutMiddleware(\Illuminate\Auth\Middleware\EnsureEmailIsVerified::class); // Fixture users have no verification column.
        $url = route('admin.leases.undo-checkout', self::RENEWED);
        $status = fn () => DB::table('leases')->where('id', self::RENEWED)->value('status');

        $this->getJson($url)->assertOk()->assertJson(['returns_to' => 'CURRENT', 'charges' => []]);
        $this->patchJson($url, [])->assertStatus(422);

        $this->allowed = false;
        $this->getJson($url)->assertForbidden();
        $this->patch($url, ['reason' => 'x'])->assertRedirect()->assertSessionHas('error', 'You have no permission.');
        $this->allowed = true;

        $this->actingAs(User::findOrFail('stranger'));
        $this->getJson($url)->assertForbidden();
        $this->patch($url, ['reason' => 'x'])->assertForbidden();
        $this->assertSame('Check Out', $status());

        $this->actingAs(User::findOrFail('manager'));
        $this->patch($url, ['reason' => 'Clicked by mistake'])->assertRedirect()->assertSessionHas('success');
        $this->assertSame('Renew', $status());
    }

    public function test_table_shows_the_button_only_while_the_undo_is_possible(): void
    {
        $route = app('router')->getRoutes()->getByName('admin.leases.index');
        $route->bind(request());
        request()->setRouteResolver(fn () => $route);
        view()->share('errors', new \Illuminate\Support\ViewErrorBag());
        $shown = function (string $status, ?string $refund): bool {
            $lease = (new Lease())->forceFill(['id' => 'x', 'status' => $status, 'is_current' => true, 'leasable_type' => Unit::class])
                ->setRelation('charges', new Collection())->setRelation('latestRefund', $refund ? new Refund(['status' => $refund]) : null);

            return str_contains(Blade::render(
                '<x-table.lease-table :leases="$leases" :showLeaseable="false" :showOwner="false" :showTenant="false" />',
                ['leases' => new Collection([$lease])]
            ), route('admin.leases.undo-checkout', 'x'));
        };

        $this->assertTrue($shown('Check Out', 'draft'));
        $this->assertTrue($shown('Check Out', null));
        foreach ([['Check Out', 'pending'], ['Check Out', 'approved'], ['Check Out', 'paid'], ['Renew', null], ['cancelled', null]] as [$status, $refund]) {
            $this->assertFalse($shown($status, $refund), $status.' / '.$refund);
        }
        $this->allowed = false;
        $this->assertFalse($shown('Check Out', 'draft'));
    }

    /** A 2028 lease entered as new after the renewed term was checked out, with one paid rent and a paid deposit on each. */
    private function separateNextLease(): string
    {
        $next = '01kd0000000000000000000001';
        $this->checkOut();
        $this->lease($next, ['status' => 'New', 'start_date' => '2027-11-01', 'end_date' => '2028-10-31']);
        foreach (['first' => 50000, $next => 70000] as $lease => $cents) {
            DB::table('lease_charges')->insert(['id' => "deposit-$lease", 'lease_id' => $lease, 'charge_type' => 'refundable', 'amount' => $cents]);
            DB::table('invoices')->insert(['id' => "invoice-$lease", 'lease_id' => $lease, 'invoice_no' => "INV-$lease", 'status' => 'paid', 'total_amount' => $cents, 'amount_paid' => $cents]);
            DB::table('invoice_items')->insert(['id' => "item-$lease", 'invoice_id' => "invoice-$lease", 'lease_charge_id' => "deposit-$lease", 'amount' => $cents]);
            DB::table('transaction_allocations')->insert(['invoice_item_id' => "item-$lease", 'amount_cents' => $cents]);
        }
        DB::table('units')->where('id', 'unit')->update(['status' => 'Maintenance']);

        return $next;
    }

    public function test_link_renewal_previews_first_then_links_without_touching_invoices(): void
    {
        $next = $this->separateNextLease();
        $snapshot = fn () => array_map(fn ($table) => DB::table($table)->orderBy('id')->get()->toArray(),
            ['invoices', 'invoice_items', 'transaction_allocations', 'lease_charges']);
        $money = $snapshot();
        $leases = DB::table('leases')->orderBy('id')->get()->toArray();
        $arguments = ['previous' => self::RENEWED, 'next' => $next];

        $this->artisan('leases:link-renewal', $arguments)
            ->expectsOutputToContain('after linking: RM 1,200.00')->expectsOutputToContain('counted twice')
            ->expectsOutputToContain('nothing was saved')->assertSuccessful();
        $this->artisan('leases:link-renewal', $arguments + ['--apply' => true])->expectsOutputToContain('--reason')->assertFailed();
        $this->assertEquals($leases, DB::table('leases')->orderBy('id')->get()->toArray());

        $this->artisan('leases:link-renewal', $arguments + ['--apply' => true, '--reason' => 'Entered as new by mistake'])->assertSuccessful();
        $previous = Lease::findOrFail(self::RENEWED);
        $linked = Lease::findOrFail($next);
        $this->assertSame(['Renew', false, null], [$previous->status, $previous->is_current, $previous->checked_out_at]);
        $this->assertSame(['Renew', true, self::RENEWED], [$linked->status, $linked->is_current, $linked->parent_lease_id]);
        $this->assertSame(RefundStatus::CANCELLED, Refund::where('lease_id', self::RENEWED)->sole()->status);
        $this->assertSame(120000, app(RefundService::class)->getDepositCollectedCents($linked));
        $this->assertSame('occupied', strtolower(DB::table('units')->where('id', 'unit')->value('status')));
        $this->assertStringContainsString('Entered as new by mistake', DB::table('audit_logs')->where('event', 'renewal_linked')->value('new_values'));
        $this->assertEquals($money, $snapshot());
        $this->artisan('leases:link-renewal', $arguments)->expectsOutputToContain('already a renewal')->assertFailed();
    }

    public function test_link_renewal_refuses_leases_that_do_not_follow_each_other(): void
    {
        $next = $this->separateNextLease();
        $refused = function (string $table, string $id, array $change, string $message) use ($next) {
            $before = (array) DB::table($table)->where('id', $id)->first(array_keys($change));
            DB::table($table)->where('id', $id)->update($change);
            $this->artisan('leases:link-renewal', ['previous' => self::RENEWED, 'next' => $next, '--apply' => true, '--reason' => 'x'])
                ->expectsOutputToContain($message)->assertFailed();
            $this->assertNull(DB::table('leases')->where('id', $next)->where('parent_lease_id', self::RENEWED)->value('id'));
            DB::table($table)->where('id', $id)->update($before);
        };
        $refused('leases', $next, ['tenant_id' => 'someone-else'], 'different tenants');
        $refused('leases', $next, ['leasable_id' => 'other-unit'], 'different places');
        $refused('leases', $next, ['start_date' => '2027-10-31'], 'must start after');
        $refused('leases', $next, ['status' => 'cancelled', 'is_current' => false], 'must be a current lease');
        $refused('refunds', Refund::where('lease_id', self::RENEWED)->sole()->id, ['status' => 'pending'], 'waiting for approval');

        DB::table('invoices')->insert(['id' => 'owed', 'lease_id' => self::RENEWED, 'status' => 'unpaid', 'amount_balance' => 100]);
        $refused('leases', $next, ['status' => 'New'], 'unpaid invoices');
        DB::table('invoices')->where('id', 'owed')->delete();
        $this->lease('third', ['status' => 'New', 'start_date' => '2028-11-01', 'end_date' => '2029-10-31']);
        $refused('leases', $next, ['status' => 'New'], 'already has another current lease');
    }
}
