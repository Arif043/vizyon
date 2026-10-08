<?php

declare(strict_types=1);

return [
    'debug' => filter_var(getenv('APP_DEBUG') ?: 'false', FILTER_VALIDATE_BOOLEAN),
    'base_path' => rtrim(getenv('APP_BASE_PATH') ?: '', '/'),
];
