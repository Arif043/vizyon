<?php

declare(strict_types=1);

use Slim\App;

return static function (App $app): void {
    (require dirname(__DIR__) . '/src/Feature/System/routes.php')($app);
    (require dirname(__DIR__) . '/src/Feature/Auth/routes.php')($app);
    (require dirname(__DIR__) . '/src/Feature/ApiAccess/routes.php')($app);
    (require dirname(__DIR__) . '/src/Feature/Dashboard/routes.php')($app);
    (require dirname(__DIR__) . '/src/Feature/Media/routes.php')($app);
    (require dirname(__DIR__) . '/src/Feature/General/routes.php')($app);
    (require dirname(__DIR__) . '/src/Feature/Content/routes.php')($app);
    (require dirname(__DIR__) . '/src/Feature/Blog/routes.php')($app);
    (require dirname(__DIR__) . '/src/Feature/Popup/routes.php')($app);
    (require dirname(__DIR__) . '/src/Feature/Mail/routes.php')($app);
    (require dirname(__DIR__) . '/src/Feature/Appointment/routes.php')($app);
    (require dirname(__DIR__) . '/src/Feature/Download/routes.php')($app);
    (require dirname(__DIR__) . '/src/Feature/Funnel/public-routes.php')($app);
    (require dirname(__DIR__) . '/src/Feature/Funnel/routes.php')($app);
    (require dirname(__DIR__) . '/src/Feature/Application/routes.php')($app);
    (require dirname(__DIR__) . '/src/Feature/Sale/routes.php')($app);
    (require dirname(__DIR__) . '/src/Feature/Email/routes.php')($app);
    (require dirname(__DIR__) . '/src/Feature/Statistics/routes.php')($app);
    (require dirname(__DIR__) . '/src/Feature/Preview/routes.php')($app);
    (require dirname(__DIR__) . '/src/Feature/Visual/routes.php')($app);
    (require dirname(__DIR__) . '/src/Feature/Website/routes.php')($app);
};
