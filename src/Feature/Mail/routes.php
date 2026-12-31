<?php

declare(strict_types=1);

use Slim\App;
use Vizyon\Feature\Mail\Controller\MailFeedbackController;
use Vizyon\Shared\Http\ApiExceptionMiddleware;

return static function (App $app): void {
    // Called by the sending service, so without session or CSRF; the secret in the URL is the proof.
    $app->post('/api/v1/mail/feedback/{token:[A-Za-z0-9_-]{32,128}}', [MailFeedbackController::class, 'receive'])->add(ApiExceptionMiddleware::class);
};
