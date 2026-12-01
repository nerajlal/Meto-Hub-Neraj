<?php

return [
    'policies' => ['updated_at' => '2026-10-18', 'refund_days' => 7],
    'seo' => ['google_site_verification' => env('PLATFORM_GOOGLE_SITE_VERIFICATION')],
    'analytics' => [
        'google_tag' => env('PLATFORM_GOOGLE_TAG', 'G-BRLSZ74E9Y'),
        'meta_pixel_id' => env('PLATFORM_META_PIXEL_ID'),
        'first_party_enabled' => env('LANDING_ANALYTICS_ENABLED', true),
        'retention_days' => (int) env('LANDING_ANALYTICS_RETENTION_DAYS', 90),
    ],
    'contact' => [
        'email' => 'metohub@metora.in',
        'phone' => '+91 8547470675',
        'phone_uri' => '+918547470675',
        'location' => 'Infopark, Kochi',
    ],
];
