<?php

return [
    'early_payment_config' => [
        'number' => 14,
        'mode' => 'days',
        'days' => 14,
    ],
    // Reuse the reference schedules so tariff defaults have one source of truth.
    // Who pays a metered place's water bill: tenants pay their own lease days (owner pays the rest), or the owner pays all.
    // Master meters (meters with active sub-meters) are left out of invoicing unless set as shared, to avoid double billing.
    'utility_payer_config' => ['mode' => 'tenant_period', 'skip_master_meters' => true],

    'utility_tariff_config' => [
        'default_profile' => 'water_perak_domestic',
        'profiles' => (require __DIR__.'/utility_tariffs.php')['profiles'],
    ],
    'late_penalty_config' => [
        'grace_period_days' => 0,
        'calculation_type' => 'fixed',
        'amount' => 500, //cent
        'maximum_amount' => 0,
        'frequency' => 1,
        'applicable_categories' => ['rent'],
    ],
    'processing_fee_config' => [
        'processing amount' => 10,
        'applicable_payment_method' => [\App\Enums\PaymentMethod::CASH->value],
    ],
    'payment_config' => [
        'allow_unpaid_penalty' => false, // false = default is pay all or nothing
        'auto_pay_from_wallet' => true, // pays tenant and owner invoices from the payer's wallet
    ],
    // Invoice tab: Invoice::PAYMENT_ORDER_GROUPS whose invoices must wait for earlier unpaid ones
    // of the same group on the lease (all ticked by default, as before).
    'payment_order_config' => [
        'oldest_first_groups' => ['rent', 'deposit', 'one_time', 'water', 'manual', 'maintenance', 'adjustment'],
    ],
    // Printed under the statement of account of a property, unit or room. Empty = no note.
    'statement_config' => [
        'note' => '',
    ],
    'fee_types_config' => [
        'rent_daily_rental'                    => ['is_active' => true],
        'rent_weekly_rental'                   => ['is_active' => true],
        'rent_monthly_rental'                  => ['is_active' => true],
        'rent_yearly_rental'                   => ['is_active' => true],
        'service_agreement_fee'                => ['is_active' => true],
        'service_late_payment_penalty'         => ['is_active' => true],
        'deposit_security_deposit'             => ['is_active' => true],
        'deposit_utilities_deposit'            => ['is_active' => true],
        'deposit_security_utilities_deposit'   => ['is_active' => true],
        'management_management_fee'            => ['is_active' => true],
    ],
    'due_date_config' => [
        'days' => 7,
        'recurring_type' => 'manual',
        'recurring_feq' => 'before',
        'recurring_feq_days' => 1,
    ],
    // Auto-generated owner invoices for active properties, units and rooms.
    // Each rule: targets (property|unit|room), fee_type_id, amount (cents), property_prices (property ID => cents),
    // billing_day (1-28 or 'last'), bill_for (current|next month).
    'owner_billing_config' => [
        'rules' => [],
    ],
    // Lease display: add the road (Jalan) number from the address to the place name, e.g. 23-1-1(10). Off by default.
    'lease_display_config' => ['show_road_no' => false, 'apply_to' => ['unit']],
    // Use of Premises: unit floors and unit types that use it (e.g. floor G = shop lots). Empty = no place uses it.
    // See App\Services\PremisesUseService.
    'lease_agreement_config' => ['premises_use_floors' => [], 'premises_use_unit_types' => [], 'premises_use_template_id' => null],
    'pending_renewal_config' => [
        'number' => 3,
        'mode' => 'months',
        'days' => 90
    ],
];
