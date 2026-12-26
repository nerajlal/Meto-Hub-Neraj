<?php

return [
    // Blank uses APP_URL's hostname, keeping test and production namespaces separate.
    'base' => env('STOREFRONT_DOMAIN'),
    'wildcard_ready' => env('STOREFRONT_WILDCARD_READY', false),
    'auto_custom_domain_tls' => env('STOREFRONT_AUTO_DOMAIN_TLS', false),
    'caddy_ask_secret' => env('CADDY_TLS_ASK_SECRET'),
    'reserved' => ['www', 'test', 'admin', 'api', 'app', 'mail', 'smtp', 'ftp', 'status', 'support', 'staging', 'dev', 'assets', 'cdn', 'autodiscover'],
];
