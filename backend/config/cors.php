<?php

$appEnv = (string) env('APP_ENV', 'production');
$isLocalOrTesting = in_array($appEnv, ['local', 'testing'], true);

$configuredOrigins = array_values(array_filter(array_map(
    static fn (string $origin): string => rtrim(trim($origin), '/'),
    explode(',', (string) env('CLIENT_ORIGIN', '')),
)));

$allowedOrigins = array_values(array_unique([
    ...$configuredOrigins,
    ...($isLocalOrTesting ? ['http://localhost:3000', 'http://127.0.0.1:3000'] : []),
]));

return [
    'paths' => ['public/*', 'admin/*'],
    'allowed_methods' => ['*'],
    'allowed_origins' => $allowedOrigins,
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 600,
    'supports_credentials' => false,
];
