<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Middleware\{CsrfMiddleware, RequireAdminMiddleware, SessionMiddleware};
use Vizyon\Feature\General\Controller\GeneralController;
use Vizyon\Feature\General\Controller\LlmsController;
use Vizyon\Shared\Http\ApiExceptionMiddleware;
use Slim\App;

return static function (App $app): void {
    $app->get('/api/v1/admin/settings/llms', [LlmsController::class, 'read'])
        ->add(RequireAdminMiddleware::class)->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
    $app->post('/api/v1/admin/settings/llms', [LlmsController::class, 'save'])
        ->add(RequireAdminMiddleware::class)->add(CsrfMiddleware::class)->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
    $app->get('/api/v1/admin/settings/robots', [\Vizyon\Feature\General\Controller\RobotsController::class, 'read'])
        ->add(RequireAdminMiddleware::class)->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
    $app->post('/api/v1/admin/settings/robots', [\Vizyon\Feature\General\Controller\RobotsController::class, 'save'])
        ->add(RequireAdminMiddleware::class)->add(CsrfMiddleware::class)->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
    $app->get('/api/v1/admin/settings/mail-texts', [\Vizyon\Feature\General\Controller\MailTextsController::class, 'read'])
        ->add(RequireAdminMiddleware::class)->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
    $app->post('/api/v1/admin/settings/mail-texts', [\Vizyon\Feature\General\Controller\MailTextsController::class, 'save'])
        ->add(RequireAdminMiddleware::class)->add(CsrfMiddleware::class)->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
    $app->get('/api/v1/admin/general/content', [\Vizyon\Feature\General\Controller\GeneralContentController::class, 'read'])
        ->add(RequireAdminMiddleware::class)->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
    $app->post('/api/v1/admin/general/content', [\Vizyon\Feature\General\Controller\GeneralContentController::class, 'save'])
        ->add(RequireAdminMiddleware::class)->add(CsrfMiddleware::class)->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
    $app->get('/api/v1/general', [GeneralController::class, 'get'])->add(ApiExceptionMiddleware::class);
    $app->get('/api/v1/admin/general/social-profiles', [GeneralController::class, 'socialProfiles'])
        ->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
    $app->get('/api/v1/general/presentation-options', [GeneralController::class, 'presentationOptions'])->add(ApiExceptionMiddleware::class);
    foreach (['social-profiles' => 'saveSocialProfiles', 'presentation' => 'savePresentation', 'initialize' => 'initialize'] as $path => $action) {
        $app->post('/api/v1/admin/general/' . $path, [GeneralController::class, $action])
            ->add(RequireAdminMiddleware::class)->add(CsrfMiddleware::class)->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
    }
    $app->post('/api/v1/admin/general', [GeneralController::class, 'save'])
        ->add(RequireAdminMiddleware::class)->add(CsrfMiddleware::class)->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
    $app->post('/api/v1/admin/general/seo', [GeneralController::class, 'saveSeo'])
        ->add(RequireAdminMiddleware::class)->add(CsrfMiddleware::class)->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
};
