<?php

namespace Tests\Feature;

use App\Models\{AuditLog, BankDetail, User};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

/** Secrets never reach the audit log, and only the platform super admin can read it. */
class AuditLogTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->assertSame('sqlite', DB::connection()->getDriverName());

        Schema::create('users', function (Blueprint $t) {
            $t->ulid('id')->primary(); $t->string('name'); $t->string('email')->unique(); $t->string('password');
            $t->string('role'); $t->string('status')->default('active'); $t->json('account_permissions')->nullable();
            $t->timestamp('email_verified_at')->nullable(); $t->rememberToken(); $t->string('invite_token_hash')->nullable();
            $t->softDeletes(); $t->timestamps();
        });
        Schema::create('bank_details', function (Blueprint $t) {
            $t->ulid('id')->primary(); $t->string('bank_name'); $t->string('bank_code')->nullable(); $t->string('account_holder_name');
            $t->text('account_number'); $t->timestamp('verified_at')->nullable(); $t->string('verified_by')->nullable(); $t->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->ulid('id')->primary(); $t->ulid('user_id')->nullable(); $t->string('event'); $t->string('auditable_type');
            $t->string('auditable_id')->nullable(); $t->longText('old_values')->nullable(); $t->longText('new_values')->nullable();
            $t->string('ip_address', 45)->nullable(); $t->text('user_agent')->nullable(); $t->timestamps();
        });
    }

    public function test_user_changes_are_logged_without_password_or_tokens(): void
    {
        $user = $this->user('agentAdmin');
        $user->forceFill(['remember_token' => 'remember-me-1'])->save();
        $oldHash = $user->password;

        $user->update(['name' => 'New Name', 'password' => 'another-secret']);

        $log = AuditLog::where('event', 'updated')->latest('id')->first();
        $this->assertSame('Test agentAdmin', $log->old_values['name']);
        $this->assertSame('New Name', $log->new_values['name']);
        $this->assertSame(AuditLog::MASK, $log->old_values['password']);
        $this->assertSame(AuditLog::MASK, $log->new_values['password']);

        $stored = DB::table('audit_logs')->get()->toJson();
        foreach ([$oldHash, $user->password, 'remember-me-1'] as $secret) {
            $this->assertStringNotContainsString(trim(json_encode($secret), '"'), stripslashes($stored));
            $this->assertStringNotContainsString($secret, stripslashes($stored));
        }
    }

    public function test_bank_account_numbers_are_not_logged(): void
    {
        $bank = BankDetail::create(['bank_name' => 'Maybank', 'account_holder_name' => 'A', 'account_number' => '512345678901']);
        $bank->update(['account_holder_name' => 'B', 'account_number' => '598765432109']);

        $stored = DB::table('audit_logs')->get()->toJson();
        $this->assertStringNotContainsString('512345678901', $stored);
        $this->assertStringNotContainsString('598765432109', $stored);
        $this->assertSame(AuditLog::MASK, AuditLog::where('event', 'updated')->first()->new_values['account_number']);
    }

    public function test_only_the_super_admin_can_open_the_audit_log(): void
    {
        $log = $this->log();
        foreach (['tenant', 'agentAdmin', 'ownerAdmin'] as $role) {
            $user = $this->user($role);
            $this->actingAs($user)->getJson(route('admin.audit.index'))->assertForbidden();
            $this->actingAs($user)->postJson(route('admin.audit.details', $log), ['password' => 'secret-1'])->assertForbidden();
        }
    }

    public function test_details_are_sent_only_after_the_password_is_confirmed(): void
    {
        $log = $this->log();
        $this->actingAs($this->user('admin'));

        $page = $this->app->make(\App\Http\Controllers\AuditLogController::class)->index(request())->getData()['logs'];
        $entry = $page->firstWhere('id', $log->id);
        $this->assertNotNull($entry);
        $this->assertArrayNotHasKey('old_values', $entry->getAttributes());
        $this->assertArrayNotHasKey('new_values', $entry->getAttributes());

        $url = route('admin.audit.details', $log);
        $this->postJson($url)->assertStatus(422);
        $this->postJson($url, ['password' => 'wrong'])->assertStatus(422)->assertJsonMissing(['name' => 'Private']);
        $this->postJson($url, ['password' => ['secret-1']])->assertStatus(422);
        $this->postJson($url, ['password' => 'secret-1'])->assertOk()
            ->assertExactJson(['old' => null, 'new' => ['name' => 'Private']]);
    }

    private function log(): AuditLog
    {
        return AuditLog::create(['event' => 'created', 'auditable_type' => User::class, 'auditable_id' => 'x', 'new_values' => ['name' => 'Private']]);
    }

    private function user(string $role): User
    {
        return User::withoutEvents(function () use ($role) {
            $user = new User;
            $user->forceFill([
                'id' => strtolower((string) \Illuminate\Support\Str::ulid()), 'name' => "Test {$role}", 'email' => "{$role}@mail.test",
                'password' => 'secret-1', 'role' => $role, 'email_verified_at' => now(),
            ])->save();

            return $user;
        });
    }
}
