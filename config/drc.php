<?php

/*
| Destin Rent A Car switches.
| approval_labels: the violet "Needs client approval" / "Not configured" / "Price to be confirmed" labels.
| Turned off on Dec 9 at the owner's request; rule statuses are still stored, so this can be turned back on.
*/
return [
    'approval_labels' => (bool) env('DRC_APPROVAL_LABELS', false),

    // Tests only: milliseconds a hold waits inside its lock, so the concurrency test truly overlaps.
    'hold_lock_delay_ms' => (int) env('DRC_HOLD_LOCK_DELAY_MS', 0),
];
