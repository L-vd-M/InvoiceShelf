<?php

return [
    // Closed by default. Production must not open signup without the owner switching it on.
    'enabled' => (bool) env('SIGNUP_ENABLED', false),

    'terms_url' => env('SIGNUP_TERMS_URL'),
    'privacy_url' => env('SIGNUP_PRIVACY_URL'),

    // Terms version recorded against the user when they accept.
    'terms_version' => env('SIGNUP_TERMS_VERSION', '1'),

    'verification_ttl_minutes' => (int) env('SIGNUP_VERIFICATION_TTL_MINUTES', 1440),

    // Comma separated extra domains to refuse, on top of the built-in list.
    'blocked_domains' => array_values(array_unique(array_merge([
        'mailinator.com', 'guerrillamail.com', 'guerrillamail.net', '10minutemail.com', 'tempmail.com',
        'temp-mail.org', 'throwawaymail.com', 'yopmail.com', 'trashmail.com', 'sharklasers.com',
        'getnada.com', 'maildrop.cc', 'dispostable.com', 'fakeinbox.com', 'mintemail.com',
    ], array_filter(array_map('trim', explode(',', (string) env('SIGNUP_BLOCKED_DOMAINS', ''))))))),
];
