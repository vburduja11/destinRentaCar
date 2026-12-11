<?php

/*
| Destin Rent A Car switches.
| approval_labels: the violet "Needs client approval" / "Not configured" / "Price to be confirmed" labels.
| Turned off on Dec 9 at the owner's request; rule statuses are still stored, so this can be turned back on.
*/
return [
    // Notion I8 retention, in days (the "e.g." values there; owner to confirm). Bookings, payments, agreements
    // and inspections are never pruned here: their period needs the owner's accountant.
    'retention' => [
        'stripe_events' => (int) env('DRC_KEEP_WEBHOOK_DAYS', 90),
        'email_logs' => (int) env('DRC_KEEP_EMAIL_LOG_DAYS', 365),
        'activity_log' => (int) env('DRC_KEEP_ACTIVITY_DAYS', 730),
        'expired_holds' => (int) env('DRC_KEEP_EXPIRED_HOLD_DAYS', 1),
        // db:dump: nightly mysqldump files in storage/app/backups/mysql.
        'db_dumps' => (int) env('DRC_KEEP_DB_DUMP_DAYS', 14),
    ],

    // Staff must use an authenticator app to log in (Notion I8). Off until launch so test logins stay simple.
    // Counter staff on the shared iPad are signed out after this many quiet minutes (Notion I8 "shorter session").
    'counter_idle_minutes' => (int) env('DRC_COUNTER_IDLE_MINUTES', 30),

    'mfa_required' => (bool) env('DRC_MFA_REQUIRED', env('APP_ENV') === 'production'),

    'approval_labels' => (bool) env('DRC_APPROVAL_LABELS', false),

    // Attach the PDFs to emails. Off in the test suite for speed; the email tests turn it on.
    'email_pdfs' => (bool) env('DRC_EMAIL_PDFS', true),

    // Tests only: milliseconds a hold waits inside its lock, so the concurrency test truly overlaps.
    'hold_lock_delay_ms' => (int) env('DRC_HOLD_LOCK_DELAY_MS', 0),
];
