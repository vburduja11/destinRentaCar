<?php

/*
| First admin user (Owner role), created by Database\Seeders\AdminUserSeeder.
| Values come from .env only: no password is ever hard-coded.
*/
return [
    'name' => env('ADMIN_NAME', 'Site Owner'),
    'email' => env('ADMIN_EMAIL'),
    'password' => env('ADMIN_PASSWORD'),
];
