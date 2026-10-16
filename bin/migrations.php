<?php

declare(strict_types=1);

use Doctrine\Migrations\Tools\Console\ConsoleRunner;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Core\ApplicationFactory;

require_once $GLOBALS['_composer_autoload_path'] ?? dirname(__DIR__) . '/vendor/autoload.php';
$container = ApplicationFactory::container(getcwd());
$dependencies = \Vizyon\Shared\Persistence\MigrationFactory::create($container->get(EntityManagerInterface::class));
ConsoleRunner::run([], $dependencies);
