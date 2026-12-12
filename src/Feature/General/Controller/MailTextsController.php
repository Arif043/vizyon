<?php

declare(strict_types=1);

namespace Vizyon\Feature\General\Controller;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\General\Service\MailTextService;
use Vizyon\Shared\Http\JsonResponder;

/** Administrator-only editor endpoints for the texts of the e-mails Vizyon sends. */
final class MailTextsController
{
    /** Receives the CMS services; authorization happens in the route middleware and again in the service. */
    public function __construct(private MailTextService $texts, private AuthService $auth, private JsonResponder $json) {}

    /** Returns the mails, languages, current texts and defaults. */
    public function read(Request $request, Response $response): Response
    {
        return $this->json->respond($response, ['data' => $this->texts->read()])->withHeader('Cache-Control', 'no-store');
    }

    /** Saves the texts of one language. */
    public function save(Request $request, Response $response): Response
    {
        $data = $this->texts->save($this->auth->requireUser(), $request->getParsedBody());
        return $this->json->respond($response, ['data' => $data])->withHeader('Cache-Control', 'no-store');
    }
}
