<?php

return [
    'modules' => [
        'profile menu'      => ['view package', 'boost limit', 'setting'],
        'dashboard'         => ['tab', 'lease list', 'pending refund list', 'ongoing maintenance list', 'invoice list', 'property analysis', 'unit analysis', 'room analysis'],
        'owner'             => ['tab', 'create', 'edit', 'bulk edit', 'delete', 'show'],
        'tenant'            => ['tab', 'create', 'edit', 'bulk edit', 'delete', 'show', 'view IC', 'modify bank details'],
        'property'          => ['tab', 'create', 'edit', 'bulk edit', 'delete', 'show unit', 'view room assets'],
        'unit'              => ['create', 'edit', 'delete', 'show room'],
        'room'              => ['create', 'edit', 'delete', 'show'],
        'leases'            => ['tab', 'agreement template', 'lease controller', 'upload stamping', 'view agreement', 'renew lease', 'check out lease' => ['add fee type', 'add deduction item', 'save draft', 'set as pending', 'reject refund', 'approve refund', 'revoke refund approval', 'proceed refund', 'create refund adjustment'], 'cancel lease', 'show', 'auto generate invoice', 'add manual invoice', 'modify lease'],
        'invoice'           => ['tab', 'void', 'view invoice', 'view receipt', 'view payment proof', 'record payment' => ['edit penalty', 'remove penalty', 'edit processing fee', 'remove processing fee']],
        'fee types'         => ['view', 'create', 'edit', 'change status', 'delete', 'rent', 'deposit', 'utility', 'service', 'penalty', 'management', 'invoice', 'item'],
        'utilities'         => ['tab', 'enter readings', 'manage meters', 'reading history', 'generate invoices', 'manage charges', 'correct invoices', 'tariff tab', 'edit tariffs', 'import water history'],
        'trial balance'     => ['tab', 'print', 'mark day as checked', 'manage accounts'],
        'reports'           => ['tab', 'create', 'edit', 'delete', 'share'],
        'document template' => ['create', 'preview', 'print', 'edit', 'set active document'],
        'service request'   => ['tab', 'reply'],
        'maintenance'       => ['tab', 'view', 'create', 'edit', 'assign', 'complete'],
        'staff'             => ['tab', 'create', 'edit', 'delete', 'show'],
        'settings'          => ['payment tab', 'late payment setting', 'edit late payment', 'payment collection setting', 'edit payment collection', 'lease tab', 'recurring invoice setting', 'edit recurring invoice', 'pending renewal setting', 'edit pending renewal', 'agreement fields setting', 'edit agreement fields', 'utility tab', 'edit utility meter prices', 'system tab', 'place names setting', 'edit place names', 'manage passkeys', 'user role tab', 'create new role', 'edit user role', 'delete user role']
    ],
];
