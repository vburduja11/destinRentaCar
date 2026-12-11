<?php

/*
| First admin user (Owner role), created by Database\Seeders\AdminUserSeeder.
| Values come from .env only: no password is ever hard-coded.
*/
return [
    'name' => env('ADMIN_NAME', 'Site Owner'),
    'email' => env('ADMIN_EMAIL'),
    'password' => env('ADMIN_PASSWORD'),
    // SEO phase 2: the agency login (Agency role, above the owner). Optional; set only on the agency's servers.
    'agency_name' => env('AGENCY_NAME', 'Agency'),
    'agency_email' => env('AGENCY_EMAIL'),
    'agency_password' => env('AGENCY_PASSWORD'),
    // Extra addresses for the weekly SEO report (comma-separated), with or without an admin login.
    'agency_report_to' => array_values(array_filter(array_map('trim', explode(',', (string) env('AGENCY_REPORT_TO', ''))))),
    // Secret for the read-only JSON feed at /agency-feed/seo.json (the agency's own dashboard). Empty = feed off.
    'agency_feed_token' => env('AGENCY_FEED_TOKEN'),
];
