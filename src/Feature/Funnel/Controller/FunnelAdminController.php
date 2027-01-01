<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Controller;

use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Funnel\Service\FunnelService;
use Vizyon\Shared\Http\{JsonResponder, MultipartPayload};

/** Maps dashboard requests to the funnels: the list with numbers, saving one diagram and its costs. */
final class FunnelAdminController
{
    /** Receives identity, the use cases and JSON presentation. */
    public function __construct(private AuthService $auth, private FunnelService $funnels, private JsonResponder $json) {}

    /** Lists the funnels with the numbers of a period. */
    public function overview(Request $request, Response $response): Response
    {
        return $this->json->respond($response, ['data' => $this->funnels->overview($this->auth->requireUser(), $request->getQueryParams())]);
    }

    /** Saves the diagram of one funnel; with images or videos the body is multipart with `payload` and the files. */
    public function save(Request $request, Response $response, array $args): Response
    {
        return $this->json->respond($response, ['data' => $this->funnels->save($this->auth->requireUser(), $args['id'],
            MultipartPayload::body($request, 'invalid_funnel', 'Funneldaten'), $request->getQueryParams(), $request->getUploadedFiles())]);
    }

    /** Saves value and costs of one funnel. */
    public function spend(Request $request, Response $response, array $args): Response
    {
        return $this->json->respond($response, ['data' => $this->funnels->spend($this->auth->requireUser(), $args['id'], $request->getParsedBody(), $request->getQueryParams())]);
    }
}
