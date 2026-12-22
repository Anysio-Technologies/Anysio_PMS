<?php

return [
    'default' => [
        'title' => 'Anysio',
        'body' => 'You have a new notification. Open Anysio to view it.',
    ],
    'test' => [
        'title' => 'Anysio',
        'body' => 'Notifications are enabled on this device.',
    ],

    // Add new types here, then call NotificationService::sendType() from the
    // relevant workflow. No delivery or dropdown changes are needed.
    // in_app.title/details support scalar :data_key placeholders.
    // Push title/body support :name, :status, :subject, and :message.
    // Ticket types explicitly opt into previews after sign-out; other types stay generic.
    'types' => [
        'ticket_received' => [
            'in_app' => ['title' => 'New service request', 'details' => ':message_preview'],
            'title' => ':subject',
            'body' => ':message',
            'preview_when_signed_out' => true,
        ],
        'ticket_reply' => [
            'in_app' => ['title' => 'New service request reply', 'details' => ':message_preview'],
            'title' => ':subject',
            'body' => ':message',
            'preview_when_signed_out' => true,
        ],
        'lease_created' => [
            'in_app' => [
                'title' => ':status Lease Created: :name',
                'details' => 'A new lease has been generated and requires your review.',
            ],
            'title' => 'Anysio - Lease created',
            'body' => 'A lease has been created for :name. Open Anysio to review it.',
        ],
        'lease_pending_renewal' => [
            'in_app' => [
                'title' => 'Lease Pending Renewal',
                'details' => 'Your lease for :name is pending renewal. Please review your renewal decision.',
            ],
            'title' => 'Anysio - Lease renewal',
            'body' => 'Your lease for :name is pending renewal. Open Anysio to review it.',
        ],
        'lease_pending_renewal_notice' => [
            'in_app' => [
                'title' => 'Pending Renewal Notification Sent',
                'details' => 'A renewal notice for :name has been sent to the tenant.',
            ],
            'title' => 'Anysio - Renewal notice sent',
            'body' => 'A renewal notice for :name has been sent to the tenant.',
        ],
        'invoice_received' => [
            'in_app' => [
                'title' => 'You have received a new invoice.',
                'details' => 'Amount: RM :amount',
            ],
            'title' => 'Anysio - New invoice',
            'body' => 'Invoice :name is ready. Open Anysio to view the charges and due date.',
        ],
        'invoice_generated' => [
            'in_app' => [
                'title' => 'Invoice Generated',
                'details' => 'Amount: RM :amount',
            ],
            'title' => 'Anysio - Invoice generated',
            'body' => 'Invoice :name has been generated. Open Anysio to review it.',
        ],
        // The full reviewed message stays in the app; amounts never appear on a lock screen.
        'payment_reminder' => [
            'in_app' => ['title' => 'Payment reminder: :name', 'details' => ':message'],
            'title' => 'Anysio - Payment reminder',
            'body' => 'You have a payment reminder for :name. Open Anysio to read it.',
        ],
    ],
];
