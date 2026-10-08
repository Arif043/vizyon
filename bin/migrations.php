<?php

declare(strict_types=1);

use Doctrine\Migrations\Configuration\EntityManager\ExistingEntityManager;
use Doctrine\Migrations\Configuration\Migration\ConfigurationArray;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Tools\Console\ConsoleRunner;
use Doctrine\ORM\EntityManagerInterface;

require dirname(__DIR__) . '/vendor/autoload.php';
$container = require dirname(__DIR__) . '/config/container.php';
$dependencies = DependencyFactory::fromEntityManager(
    new ConfigurationArray(require dirname(__DIR__) . '/config/migrations.php'),
    new ExistingEntityManager($container->get(EntityManagerInterface::class)),
);
ConsoleRunner::run([], $dependencies);
