<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Controller;

use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};
use Vizyon\Feature\Download\Controller\FileResponse;
use Vizyon\Feature\Funnel\Service\{ContactRequests, PublicFunnels};
use Vizyon\Shared\Http\{ApiException, ClientAddress, JsonResponder};
use Vizyon\Shared\View\PhpRenderer;

/** Sessionless visitor endpoints: list funnels, request an e-mail link, download through it. */
final class SignUpController
{
    /** Receives the public use cases, address resolution, rendering and the base and asset paths. */
    public function __construct(private PublicFunnels $public, private ContactRequests $requests, private JsonResponder $json,
        private ClientAddress $addresses, private PhpRenderer $view, private array $settings) {}

    /** Lists the published funnels of one language. */
    public function funnels(Request $request, Response $response): Response
    {
        return $this->respond($response, ['funnels' => $this->public->funnels($request->getQueryParams()['locale'] ?? null)]);
    }

    /** Sends the confirmation e-mail; only JSON bodies are accepted, so plain cross-site forms cannot send e-mails. */
    public function request(Request $request, Response $response, array $args): Response
    {
        if (!str_starts_with(strtolower($request->getHeaderLine('Content-Type')), 'application/json')) {
            throw new ApiException(415, 'funnel_json_required', 'Bitte das Formular auf der Website verwenden.');
        }
        return $this->respond($response, $this->requests->request($args['id'], $request->getParsedBody(), $this->addresses->resolve($request)), 202);
    }

    /** Shows what a link contacts to, without confirming. */
    public function link(Request $request, Response $response, array $args): Response
    {
        return $this->respond($response, $this->requests->view($args['token']));
    }

    /** Confirms the address and sends the file. */
    public function redeem(Request $request, Response $response, array $args): Response
    {
        $file = $this->requests->redeem($args['token']);
        return $file === null ? $this->respond($response, ['confirmed' => true]) : FileResponse::send($response, $file);
    }

    /** Renders the page behind the e-mail link; the token stays in the URL fragment. */
    public function page(Request $request, Response $response): Response
    {
        return $this->view->render($response, 'website/funnel-confirm-page', [
            'basePath' => $this->settings['base_path'], 'assetsPath' => $this->settings['base_path'] . $this->settings['assets_path']]);
    }

    private function respond(Response $response, array $data, int $status = 200): Response
    {
        return $this->json->respond($response, ['data' => $data], $status);
    }
}
