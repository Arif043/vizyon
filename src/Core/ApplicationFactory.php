<?php

declare(strict_types=1);

namespace Vizyon\Core;

use League\Container\Container;
use Slim\App;
use Slim\Factory\AppFactory;

/** Boots the shared core inside an independently configured website project. */
final class ApplicationFactory
{
    /** Creates an application using project-local settings without running it. */
    public static function create(string $projectDirectory): App
    {
        $container = self::container($projectDirectory);
        $app = AppFactory::createFromContainer($container);
        $app->setBasePath($container->get('settings')['base_path']);
        (require self::directory() . '/config/routes.php')($app);
        (require self::directory() . '/config/middleware.php')($app);
        return $app;
    }

    /** Registers project-local configuration and storage while keeping core services reusable. */
    public static function container(string $projectDirectory): Container
    {
        $projectDirectory = realpath($projectDirectory);
        if ($projectDirectory === false) throw new \InvalidArgumentException('Website project directory does not exist.');
        Environment::load($projectDirectory);
        $settings = require self::directory() . '/config/settings.php';
        return require self::directory() . '/config/container.php';
    }

    /** Returns the installed core location, never the website's writable storage directory. */
    public static function directory(): string
    {
        return dirname(__DIR__, 2);
    }
}
