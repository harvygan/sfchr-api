<?php

return [
    'application_id' => env('SFCHR_ANDROID_APPLICATION_ID', 'com.example.gtechlogs'),
    'internal_token' => (string) env('SFCHR_MOBILE_UPDATE_INTERNAL_TOKEN', ''),
    'public_api_url' => rtrim((string) env('SFCHR_MOBILE_API_PUBLIC_URL', env('APP_URL', '')), '/'),
    'storage_disk' => 'mobile_updates',
    'download_link_minutes' => (int) env('SFCHR_MOBILE_UPDATE_LINK_MINUTES', 10),
];
