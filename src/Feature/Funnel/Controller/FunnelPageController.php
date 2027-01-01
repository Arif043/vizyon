<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Controller;

use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Funnel\Service\{FunnelPageWriter, FunnelService};
use Vizyon\Shared\Http\{JsonResponder, MultipartPayload};

/** Saves and removes the website pages of a funnel; answers with the funnel as the overview lists it. */
final class FunnelPageController
{
    /** Receives identity, the use cases and JSON presentation. */
    public function __construct(private AuthService $auth, private FunnelPageWriter $pages, private FunnelService $funnels, private JsonResponder $json) {}

    /** Saves one page; with images or videos the body is multipart with `payload` and the files. */
    public function save(Request $request, Response $response, array $args): Response
    {
        $actor = $this->auth->requireUser();
        $funnel = $this->pages->save($actor, $args['id'], $args['role'], MultipartPayload::body($request, 'invalid_funnel', 'Funneldaten'), $request->getUploadedFiles());
        return $this->json->respond($response, ['data' => $this->funnels->fresh($actor, $funnel, $request->getQueryParams())]);
    }

    /** Removes an optional page. */
    public function delete(Request $request, Response $response, array $args): Response
    {
        $actor = $this->auth->requireUser();
        $funnel = $this->pages->delete($actor, $args['id'], $args['role'], $request->getParsedBody());
        return $this->json->respond($response, ['data' => $this->funnels->fresh($actor, $funnel, $request->getQueryParams())]);
    }
}
