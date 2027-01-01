<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Controller;

use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};
use Vizyon\Feature\Download\Service\{DownloadRequests, FunnelEvents, Unsubscribes};
use Vizyon\Shared\Http\{ClientAddress, JsonResponder};
use Vizyon\Shared\View\PhpRenderer;

/** Sessionless funnel endpoints of visitors: count a form view and the next step, unsubscribe from follow-up e-mails. */
final class FunnelPublicController
{
    /** Receives the use cases, address resolution, rendering and the base and asset paths. */
    public function __construct(private FunnelEvents $events, private DownloadRequests $requests, private Unsubscribes $unsubscribes,
        private JsonResponder $json, private ClientAddress $addresses, private PhpRenderer $view, private array $settings) {}

    /** Counts that the form of an offer was seen; answers 204 without a body. */
    public function viewed(Request $request, Response $response, array $args): Response
    {
        $this->events->view($args['id'], $request->getParsedBody(), $this->addresses->resolve($request));
        return $response->withStatus(204);
    }

    /** Counts a click on the offer shown right after signing up; answers 204 without a body. */
    public function welcomed(Request $request, Response $response, array $args): Response
    {
        $this->events->welcome($args['id'], $request->getParsedBody(), $this->addresses->resolve($request));
        return $response->withStatus(204);
    }

    /** Counts the first click on the next step behind an e-mail link. */
    public function nextStep(Request $request, Response $response, array $args): Response
    {
        return $this->json->respond($response, ['data' => $this->requests->nextStep($args['token'])]);
    }

    /** Shows what an unsubscribe link belongs to, without unsubscribing. */
    public function subscription(Request $request, Response $response, array $args): Response
    {
        return $this->json->respond($response, ['data' => $this->unsubscribes->view($args['token'])]);
    }

    /** Unsubscribes the contact from further e-mails. */
    public function unsubscribe(Request $request, Response $response, array $args): Response
    {
        return $this->json->respond($response, ['data' => $this->unsubscribes->confirm($args['token'])]);
    }

    /** Renders the page behind the unsubscribe link; the token stays in the URL fragment. */
    public function page(Request $request, Response $response): Response
    {
        return $this->view->render($response, 'website/download-unsubscribe', [
            'basePath' => $this->settings['base_path'], 'assetsPath' => $this->settings['base_path'] . $this->settings['assets_path']]);
    }
}
