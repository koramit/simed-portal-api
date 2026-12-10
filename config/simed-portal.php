<?php

return [
    'endpoint' => env('SIMED_PORTAL_ENDPOINT'),
    'token' => env('SIMED_PORTAL_TOKEN'),
    // TLS verification of the Portal's certificate. AD passwords and patient data go over this connection.
    // - true (default): verify against the system CA store.
    // - a file path: verify against that CA bundle (e.g. the hospital's internal CA), /path/to/ca.pem.
    // - false: no verification at all. Local development only.
    'verify_ssl' => env('SIMED_PORTAL_VERIFY_SSL', true),
    // Seconds to wait for a response / for the connection. A transfer timeout is not retried,
    // so the worst case per call is about one timeout, or retry_times × connect_timeout plus pauses.
    'timeout' => env('SIMED_PORTAL_TIMEOUT', 10),
    'connect_timeout' => env('SIMED_PORTAL_CONNECT_TIMEOUT', 3),
    // Total attempts for a call that got no response (1 = no retry), and the base pause between them
    // (2×, 6×, 18×… the base). What is retried depends on the failure: see "Retries" in the README.
    'retry_times' => env('SIMED_PORTAL_RETRY_TIMES', 3),
    'retry_delay_ms' => env('SIMED_PORTAL_RETRY_DELAY_MS', 250),
    // Timezone of the Portal's date strings that carry no offset. Parsed timestamps are returned as UTC.
    'timezone' => env('SIMED_PORTAL_TIMEZONE', 'Asia/Bangkok'),
    'service_failed_message' => env('SIMED_PORTAL_SERVICE_FAILED_MESSAGE', 'Service unavailable at the moment, please try again shortly.'),
];
