<?php

return [
    /*
     * Who handles sign-in, accounts and subscription billing.
     *   local: Anysio PMS does it itself (today's behaviour).
     *   hub:   the Anysio hub does it; PMS keeps a synced copy of users, companies and subscriptions.
     * Switch back to `local` at any time to undo the move.
     */
    'driver' => env('AUTH_DRIVER', 'local'),

    'url' => rtrim((string) env('HUB_URL', ''), '/'),
    'client_id' => env('HUB_CLIENT_ID'),
    'client_secret' => env('HUB_CLIENT_SECRET'),
    'webhook_secret' => env('HUB_WEBHOOK_SECRET'),

    // Seconds a signed webhook stays valid (replay protection).
    'webhook_tolerance' => 300,

    'timeout' => 10,
];
