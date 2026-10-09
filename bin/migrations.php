<?php

declare(strict_types=1);

use Doctrine\Migrations\Configuration\EntityManager\ExistingEntityManager;
use Doctrine\Migrations\Configuration\Migration\ConfigurationArray;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Tools\Console\ConsoleRunner;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Core\ApplicationFactory;

require_once $GLOBALS['_composer_autoload_path'] ?? dirname(__DIR__) . '/vendor/autoload.php';
$container = ApplicationFactory::container(getcwd());
$dependencies = DependencyFactory::fromEntityManager(
    new ConfigurationArray(require dirname(__DIR__) . '/config/migrations.php'),
    new ExistingEntityManager($container->get(EntityManagerInterface::class)),
);
ConsoleRunner::run([], $dependencies);
