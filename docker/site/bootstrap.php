<?php

declare(strict_types=1);

use Vizyon\Core\ApplicationFactory;

// Example website of the Docker setup: a website project whose Vizyon is the checkout two folders up.
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

return ApplicationFactory::create(__DIR__);
