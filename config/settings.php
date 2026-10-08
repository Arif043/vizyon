<?php

declare(strict_types=1);

return [
    'debug' => filter_var(getenv('APP_DEBUG') ?: 'false', FILTER_VALIDATE_BOOLEAN),
    'base_path' => rtrim(getenv('APP_BASE_PATH') ?: '', '/'),
    'database_url' => getenv('DATABASE_URL') ?: '',
    'setup_token' => getenv('AUTH_SETUP_TOKEN') ?: '',
    'cookie_secure' => filter_var(getenv('AUTH_COOKIE_SECURE') ?: 'true', FILTER_VALIDATE_BOOLEAN),
];
