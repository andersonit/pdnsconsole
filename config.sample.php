<?php

// Copy to config.php and adjust credentials. Do NOT commit real secrets.
return [
    // Set to true to temporarily disable new website license purchases.
    'purchase_maintenance_mode' => false,
    'db' => [
        'dsn' => 'mysql:host=127.0.0.1;dbname=pdns_license;charset=utf8mb4',
        'user' => 'pdnscadmin',
        'pass' => 'password',
    ],
    // Absolute or relative path to RSA private key used for signing licenses
    'private_key_path' => '/var/www/pdnsconsole.com/private.pem',
    // Stripe configuration (use environment/test keys in development)
    'stripe' => [
        'secret_key' => 'sk_test_xxx',
        'publishable_key' => 'pk_test_xxx',
        'webhook_secret' => 'whsec_xxx',
        // Where to return after Billing Portal exits
        'billing_portal_return_url' => 'https://pdnsconsole.com/client/index.php',
    ],
    // SMTP (for transactional and contact emails)
    'smtp' => [
        'host' => '',
        'port' => 587,
        'secure' => 'starttls',
        'username' => '',
        'password' => '',
        'from_email' => 'no-reply@pdnsconsole.com',
        'from_name'  => 'PDNS Console',
    ],
    // listmonk mailing list (optional). When api_user/api_token are set, a
    // purchaser who checks the opt-in box at checkout is subscribed (double
    // opt-in: listmonk emails a confirmation link after payment succeeds).
    'listmonk' => [
        'base_url'  => 'https://lists.neowyze.com',
        'api_user'  => '',
        'api_token' => '',
        'list_id'   => 3,
    ],
    // Admin portal access controls
    // Set either an IP allowlist or Basic Auth credentials (recommend both)
    'ip_allow' => [
        '172.16.0.0/16',
        // '203.0.113.10',
    ],
    'admin_auth' => [
        // Username for Basic Auth
        'username' => 'admin',
        // Bcrypt password hash (generate with php -r 'echo password_hash('yourpass', PASSWORD_BCRYPT), PHP_EOL;')
        'password_hash' => '$2y$10$C9wOrfh6m2pGAAqvM1KaWO5N0xt.jz7Deaj31js2wGOVevRJgx3iy',
    ],
    // Default domain limits for quick-select (label => limit)
    'quick_limits' => [
        'Free (5)' => 5,
        'Business (Unlimited)' => 0
    ],
];
