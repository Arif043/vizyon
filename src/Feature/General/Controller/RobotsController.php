<?php

declare(strict_types=1);

namespace Vizyon\Feature\General\Controller;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\General\Model\RobotsInput;
use Vizyon\Feature\General\Service\RobotsService;
use Vizyon\Shared\Http\JsonResponder;

/** Serves public crawler text and administrator-only editor endpoints. */
final class RobotsController
{
    /** Receives CMS services rather than accessing the database in the controller. */
    public function __construct(private RobotsService $robots, private AuthService $auth, private JsonResponder $json) {}

    /** Returns the effective website-wide file without sessions or language redirects. */
    public function show(Request $request, Response $response): Response
    {
        $response->getBody()->write($this->robots->read()['content']);
        return $response->withHeader('Content-Type', 'text/plain; charset=utf-8')
            ->withHeader('X-Content-Type-Options', 'nosniff')->withHeader('Cache-Control', 'no-cache, max-age=0');
    }

    /** Reads editor state after route-level authorization. */
    public function read(Request $request, Response $response): Response
    {
        return $this->json->respond($response, ['data' => $this->robots->read()])->withHeader('Cache-Control', 'no-store');
    }

    /** Validates input and delegates transactional persistence. */
    public function save(Request $request, Response $response): Response
    {
        $data = $this->robots->save($this->auth->requireUser(), RobotsInput::fromInput($request->getParsedBody()));
        return $this->json->respond($response, ['data' => $data])->withHeader('Cache-Control', 'no-store');
    }
}
