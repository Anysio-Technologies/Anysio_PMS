<?php

namespace Tests\Feature;

use Anysio\Chatbot\Events\ToolCalled;
use Anysio\Chatbot\ToolRegistry;
use App\Chatbot\ChatbotAuditLogger;
use App\Chatbot\Tools\PrepareTenantTool;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Gate, Route, Schema};
use Tests\TestCase;

/** The chatbot prepares the Create Tenant form: who may, which values, and that the form still has these fields. */
class ChatbotPrepareTenantTest extends TestCase
{
    /** @param  list<string>  $abilities */
    private function allow(array $abilities): PrepareTenantTool
    {
        $user = new User;
        $user->id = 'staff';
        $this->actingAs($user);
        // Only these abilities, without the app's role and plan checks (those have their own tests).
        Gate::swap(new \Illuminate\Auth\Access\Gate($this->app, fn () => $user));
        Gate::before(fn ($user, string $ability) => in_array($ability, $abilities, true));

        return new PrepareTenantTool;
    }

    public function test_only_users_who_may_create_tenants_get_the_form(): void
    {
        $this->assertStringContainsString('no permission', $this->allow(['tenant.tab', 'tenant.edit'])->propose(['name' => 'Ali']));
    }

    public function test_tenant_create_is_enough(): void
    {
        $order = $this->allow(['tenant.create'])->propose(['name' => 'Ali bin Abu', 'phone' => '012-345 6789', 'email' => 'ali@example.com']);

        $this->assertSame(['name' => 'Ali bin Abu', 'email' => 'ali@example.com', 'phone' => '0123456789'], array_column($order['fields'], 'value', 'name'));
        $this->assertSame('/'.ltrim(route('admin.tenants.create', absolute: false), '/'), $order['url']);
        $this->assertNotContains('Bank Account', $order['manual']);
    }

    public function test_identity_and_bank_details_never_reach_the_form(): void
    {
        $order = $this->allow(['super-admin'])->propose(['name' => 'Ali', 'ic_number' => '900101145555', 'passport' => 'A1234567',
            'account_number' => '112233', 'bank_name' => 'X', 'address' => 'IC 900101-14-5555', 'occupation' => 'Engineer 900101145555']);

        $this->assertSame(['name'], array_column($order['fields'], 'name'));
        $this->assertSame(['Occupation', 'Address'], $order['rejected']);
        $this->assertContains('Bank Account', $order['manual']);
        $this->assertSame([], array_intersect(array_keys((new PrepareTenantTool)->fields()),
            ['ic_number', 'passport', 'bank_name', 'bank_code', 'account_holder_name', 'account_number', 'ic_photo_path', 'ssm_cert_path', 'send_login_invite']));
    }

    public function test_company_fields_only_go_with_a_company(): void
    {
        $tool = $this->allow(['tenant.create']);

        $this->assertSame(['name'], array_column($tool->propose(['name' => 'Ali', 'company_name' => 'Acme'])['fields'], 'name'));
        $this->assertSame(['tenant_type', 'name', 'company_name'],
            array_column($tool->propose(['tenant_type' => 'corporate', 'name' => 'Ali', 'company_name' => 'Acme', 'gender' => 'Male'])['fields'], 'name'));
    }

    /** Fails when someone renames or removes a field, so the chatbot is updated with the form. */
    public function test_the_form_still_has_every_field_the_chatbot_fills(): void
    {
        $this->assertTrue(Route::has('admin.tenants.create'));
        $form = file_get_contents(resource_path('views/adminSide/tenants/create.blade.php'));
        foreach ((new PrepareTenantTool)->fields() as $name => $field) {
            $this->assertStringContainsString('name="'.$name.'"', $form, $name);
            $this->assertStringContainsString('value="'.$field['label'].'"', $form, $name);
            foreach (array_keys($field['options'] ?? []) as $option) {
                $this->assertStringContainsString("'{$option}' =>", $form, $name);
            }
        }
        $this->assertStringContainsString('save-label="'.(new PrepareTenantTool)->submitLabel().'"', $form);
    }

    public function test_the_audit_log_keeps_field_names_not_personal_details(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->string('id')->primary(); $table->string('user_id')->nullable(); $table->string('event');
            $table->string('auditable_type'); $table->string('auditable_id')->nullable(); $table->longText('old_values')->nullable();
            $table->longText('new_values')->nullable(); $table->string('ip_address')->nullable(); $table->text('user_agent')->nullable();
            $table->timestamps();
        });
        $registry = new ToolRegistry($this->app);
        $registry->register(new PrepareTenantTool);
        $this->app->instance(ToolRegistry::class, $registry);
        (new ChatbotAuditLogger)->toolCalled(new ToolCalled('pms:staff', 'prepare_new_tenant', ['name' => 'Ali', 'phone' => '0123456789'], true, 'staff', []));

        $row = DB::table('audit_logs')->first();
        $this->assertSame('chatbot form prepared', $row->event);
        $this->assertStringNotContainsString('Ali', $row->new_values);
        $this->assertStringContainsString('phone', $row->new_values);
    }
}
