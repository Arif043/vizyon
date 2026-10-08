<?php

declare(strict_types=1);

use Slim\App;

return static function (App $app): void {
    (require dirname(__DIR__) . '/src/Feature/System/routes.php')($app);
    (require dirname(__DIR__) . '/src/Feature/Auth/routes.php')($app);
    (require dirname(__DIR__) . '/src/Feature/Dashboard/routes.php')($app);
};
