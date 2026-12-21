<?php

namespace App\Chatbot\Tools;

use Anysio\Chatbot\FormTool;
use Illuminate\Support\Facades\Gate;

/**
 * Prepares the Create Tenant form (adminSide/tenants/create.blade.php) for the user to check and save.
 * Uses the same permission as TenantsController::create. IC, passport, bank details and files are never
 * listed here: the user types those in the form, so they do not go through the chat.
 */
class PrepareTenantTool extends FormTool
{
    public function name(): string
    {
        return 'prepare_new_tenant';
    }

    public function description(): string
    {
        return 'Prepare the Create Tenant form when the user wants to add a new tenant (person or company). '
            .'It saves nothing. Never pass an IC number, passport number or bank details in any field.';
    }

    public function title(): string
    {
        return 'Create Tenant';
    }

    public function url(): string
    {
        return route('admin.tenants.create', absolute: false);
    }

    public function submitLabel(): string
    {
        return 'Save Tenant';
    }

    public function fields(): array
    {
        $person = ['when' => ['tenant_type' => 'individual']];
        $company = ['when' => ['tenant_type' => 'corporate']];

        return [
            'tenant_type' => ['label' => 'Tenant Type', 'options' => ['individual' => 'Individual', 'corporate' => 'Corporate'], 'default' => 'individual',
                'hint' => 'corporate only when the user says the tenant is a company'],
            'name' => ['label' => 'Full Name', 'required' => true, 'hint' => 'The person\'s name as the user wrote it; for a company, the company name'],
            'email' => ['label' => 'Login Email Address', 'format' => 'email'],
            'phone' => ['label' => 'Tenant Phone', 'format' => 'digits', 'max' => 20],
            'gender' => ['label' => 'Gender', 'options' => ['Male' => 'Male', 'Female' => 'Female'], 'hint' => 'Only when the user said it; never from the name'] + $person,
            'occupation' => ['label' => 'Occupation'] + $person,
            'address' => ['label' => 'Address', 'max' => 500, 'hint' => 'Home address of the tenant'] + $person,
            'company_name' => ['label' => 'Company Name', 'hint' => 'Same as Full Name for a company'] + $company,
            'ssm_old_number' => ['label' => 'SSM Old Number', 'max' => 50] + $company,
            'ssm_new_number' => ['label' => 'SSM New Number', 'max' => 50] + $company,
            'company_address' => ['label' => 'Company Address', 'max' => 500] + $company,
            'company_phone' => ['label' => 'Company Phone', 'format' => 'digits', 'max' => 20] + $company,
            'company_email' => ['label' => 'Company Email', 'format' => 'email'] + $company,
        ];
    }

    public function manual(array $values): array
    {
        return array_merge(
            ($values['tenant_type'] ?? 'individual') === 'corporate' ? ['SSM Certificate'] : ['IC Number / Passport Number', 'IC Photo'],
            Gate::any(['super-admin', 'tenant.modify bank details']) ? ['Bank Account'] : [],
        );
    }

    public function denied(): ?string
    {
        return Gate::any(['super-admin', 'tenant.create'])
            ? null
            : 'This user has no permission to create tenants. Tell them so and to ask their manager. Do not explain how to do it.';
    }

    protected function clean(string $name, array $spec, string $value): ?string
    {
        // An IC number written into a text field (e.g. the address) is left out.
        if (($spec['format'] ?? null) !== 'digits' && !str_starts_with($name, 'ssm_') && preg_match('/(?<!\d)\d{6}[-\s]?\d{2}[-\s]?\d{4}(?!\d)/', $value)) {
            return null;
        }

        return parent::clean($name, $spec, $value);
    }
}
