<?php

/*
| Destin Rent A Car switches.
| approval_labels: the violet "Needs client approval" / "Not configured" / "Price to be confirmed" labels.
| Turned off on Dec 9 at the owner's request; rule statuses are still stored, so this can be turned back on.
*/
return [
    // Staff must use an authenticator app to log in (Notion I8). Off until launch so test logins stay simple.
    'mfa_required' => (bool) env('DRC_MFA_REQUIRED', env('APP_ENV') === 'production'),

    'approval_labels' => (bool) env('DRC_APPROVAL_LABELS', false),

    // Attach the PDFs to emails. Off in the test suite for speed; the email tests turn it on.
    'email_pdfs' => (bool) env('DRC_EMAIL_PDFS', true),

    // Tests only: milliseconds a hold waits inside its lock, so the concurrency test truly overlaps.
    'hold_lock_delay_ms' => (int) env('DRC_HOLD_LOCK_DELAY_MS', 0),
];
