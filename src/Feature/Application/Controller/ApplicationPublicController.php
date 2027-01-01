<?php

declare(strict_types=1);

namespace Vizyon\Feature\Application\Controller;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Vizyon\Feature\Application\Service\Applications;
use Vizyon\Shared\Http\{ApiException, ClientAddress, JsonResponder};

/** Sessionless endpoints of applicants: the form, and its submission. */
final class ApplicationPublicController
{
    /** Receives the use cases and address resolution. */
    public function __construct(private Applications $applications, private JsonResponder $json, private ClientAddress $addresses) {}

    public function form(Request $request, Response $response, array $args): Response
    {
        return $this->json->respond($response, ['data' => $this->applications->form($args['id'])]);
    }

    /** Only JSON bodies are accepted, so plain cross-site forms cannot apply for somebody. */
    public function submit(Request $request, Response $response, array $args): Response
    {
        if (!str_starts_with(strtolower($request->getHeaderLine('Content-Type')), 'application/json')) {
            throw new ApiException(415, 'application_json_required', 'Bitte das Formular auf der Website verwenden.');
        }
        return $this->json->respond($response, ['data' => $this->applications->submit($args['id'], $request->getParsedBody(), $this->addresses->resolve($request))], 201);
    }
}
