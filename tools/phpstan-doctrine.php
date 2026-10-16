<?php

declare(strict_types=1);

use Vizyon\Shared\Persistence\EntityManagerFactory;

require_once dirname(__DIR__) . '/vendor/autoload.php';

// Metadata only: an explicit platform version prevents database discovery.
// Never load application settings, credentials, sessions or migrations here.
return EntityManagerFactory::create([
    'database_url' => 'mysql://localhost/phpstan?serverVersion=8.0.0',
]);
