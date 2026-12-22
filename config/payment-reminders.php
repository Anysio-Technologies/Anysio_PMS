<?php

/**
 * Payment reminders (Billing -> Payment Reminders). A manager reviews every message before it is sent.
 * The wording is only a starting point: each account can save its own in Edit Templates.
 *
 * The words listed in "placeholders" are filled in by the system. An account's own wording is refused when it has a
 * mistyped one, or leaves out one of the required ones.
 */
return [
    // Tenants reminded within this many days start unticked, so nobody is chased twice by accident.
    'recent_days' => 7,

    'placeholders' => [':tenant', ':place', ':amount', ':days', ':invoices', ':sender'],
    'required_placeholders' => [':place', ':amount'],

    'languages' => ['en' => 'English', 'zh' => '中文', 'ms' => 'Bahasa Melayu'],
    'default_language' => 'en',

    // By the days since the oldest unpaid invoice was due. The last stage has no end.
    'stages' => [
        'early' => ['label' => '1 to 7 days', 'from' => 1, 'to' => 7],
        'late' => ['label' => '8 to 30 days', 'from' => 8, 'to' => 30],
        'long' => ['label' => 'Over 30 days', 'from' => 31, 'to' => null],
    ],

    'templates' => [
        'early' => [
            'en' => "Hi :tenant,\n\nThis is a friendly reminder that :amount for :place is still unpaid. The oldest invoice was due :days day(s) ago.\n\nInvoices: :invoices\n\nIf you have already paid, please send us your payment slip. Thank you.\n\n:sender",
            'zh' => ":tenant 您好，\n\n温馨提醒：:place 还有 :amount 未付，最早的一张单已过期 :days 天。\n\n单号：:invoices\n\n如果您已经付款，请把付款凭证发给我们。谢谢。\n\n:sender",
            'ms' => "Salam :tenant,\n\nIni peringatan mesra bahawa :amount untuk :place masih belum dibayar. Invois paling lama telah lewat :days hari.\n\nInvois: :invoices\n\nJika anda sudah membayar, sila hantar slip bayaran kepada kami. Terima kasih.\n\n:sender",
        ],
        'late' => [
            'en' => "Hi :tenant,\n\n:amount for :place is now :days days overdue.\n\nInvoices: :invoices\n\nPlease pay as soon as you can. If you have already paid, send us your payment slip. If you need more time, please contact us.\n\n:sender",
            'zh' => ":tenant 您好，\n\n:place 的欠款 :amount 已过期 :days 天。\n\n单号：:invoices\n\n请尽快付款。如果您已经付款，请把付款凭证发给我们。如果需要多一点时间，请联系我们。\n\n:sender",
            'ms' => "Salam :tenant,\n\nBayaran :amount untuk :place telah lewat :days hari.\n\nInvois: :invoices\n\nSila bayar secepat mungkin. Jika anda sudah membayar, sila hantar slip bayaran kepada kami. Jika anda perlukan lebih masa, sila hubungi kami.\n\n:sender",
        ],
        'long' => [
            'en' => "Dear :tenant,\n\nOur records show that :amount for :place remains unpaid and is :days days overdue.\n\nInvoices: :invoices\n\nPlease settle this amount, or contact us to discuss how you will pay it. If you have already paid, send us your payment slip so we can update our records.\n\n:sender",
            'zh' => "尊敬的 :tenant，\n\n我们的记录显示，:place 仍有 :amount 未付，已过期 :days 天。\n\n单号：:invoices\n\n请付清这笔款项，或联系我们商量付款安排。如果您已经付款，请把付款凭证发给我们，以便更新记录。\n\n:sender",
            'ms' => "Kepada :tenant,\n\nRekod kami menunjukkan :amount untuk :place masih belum dibayar dan telah lewat :days hari.\n\nInvois: :invoices\n\nSila jelaskan jumlah ini, atau hubungi kami untuk berbincang tentang cara pembayaran. Jika anda sudah membayar, sila hantar slip bayaran supaya kami boleh mengemas kini rekod.\n\n:sender",
        ],
    ],
];
