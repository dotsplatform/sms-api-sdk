<?php

return [
    'sms-server' => [
        'url' => env('RESOURCES_SMS_EXTERNAL_HOST', 'https://sms.dots.live/'),
        'token' => env('INTERNAL_GATEWAY_TOKEN'),
        /*
         * Seconds to wait for the sms service (Http\ConnectionOptions). Without them the client waited forever.
         * A missing or non-positive value falls back to 2 s / 15 s.
         */
        'connect_timeout_seconds' => env('RESOURCES_SMS_CONNECT_TIMEOUT_SECONDS', 2),
        'timeout_seconds' => env('RESOURCES_SMS_TIMEOUT_SECONDS', 15),
    ],
];
