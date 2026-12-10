<?php

/* QA BUG-12: .env.example lists every setting this app reads, with safe defaults and no secrets. */

function exampleEnv(): array
{
    $values = [];
    foreach (file(base_path('.env.example'), FILE_IGNORE_NEW_LINES) as $line) {
        if (preg_match('/^([A-Z0-9_]+)=(.*)$/', $line, $m)) {
            $values[$m[1]] = trim($m[2], '"');
        }
    }

    return $values;
}

it('lists every key the app\'s own config reads', function () {
    $keys = [];
    foreach (['drc', 'services', 'backup', 'admin', 'honeypot'] as $file) {
        preg_match_all("/env\\('([A-Z0-9_]+)'/", (string) file_get_contents(config_path($file.'.php')), $m);
        $keys = [...$keys, ...$m[1]];
    }
    $keys = array_values(array_unique(array_filter($keys, fn ($k) => ! in_array($k, ['APP_ENV', 'APP_NAME', 'APP_URL'], true)
        && ! str_starts_with($k, 'POSTMARK_') && ! str_starts_with($k, 'RESEND_') && ! str_starts_with($k, 'AWS_') && ! str_starts_with($k, 'SLACK_'))));

    expect(array_diff([...$keys, 'SESSION_SECURE_COOKIE', 'SESSION_SAME_SITE', 'LOG_DAILY_DAYS'], array_keys(exampleEnv())))->toBe([]);
});

it('keeps every secret empty', function () {
    $env = exampleEnv();

    foreach (['APP_KEY', 'STRIPE_KEY', 'STRIPE_SECRET', 'STRIPE_WEBHOOK_SECRET', 'ADMIN_EMAIL', 'ADMIN_PASSWORD', 'BACKUP_ARCHIVE_PASSWORD'] as $secret) {
        expect($env)->toHaveKey($secret)->and($env[$secret])->toBe('');
    }
});
