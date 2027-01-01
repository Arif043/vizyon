<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Controller;

use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};
use Slim\Psr7\Stream;
use Vizyon\Feature\Download\Service\{DownloadRequests, PublicDownloads};
use Vizyon\Shared\Http\{ApiException, ClientAddress, JsonResponder};
use Vizyon\Shared\View\PhpRenderer;

/** Sessionless visitor endpoints: list offers, request an e-mail link, download through it or directly. */
final class DownloadPublicController
{
    /** Receives the public use cases, address resolution, rendering and the base and asset paths. */
    public function __construct(private PublicDownloads $public, private DownloadRequests $requests, private JsonResponder $json,
        private ClientAddress $addresses, private PhpRenderer $view, private array $settings) {}

    /** Lists the published offers of one language. */
    public function offers(Request $request, Response $response): Response
    {
        return $this->respond($response, ['offers' => $this->public->offers($request->getQueryParams()['locale'] ?? null)]);
    }

    /** Sends the confirmation e-mail; only JSON bodies are accepted, so plain cross-site forms cannot send e-mails. */
    public function request(Request $request, Response $response, array $args): Response
    {
        if (!str_starts_with(strtolower($request->getHeaderLine('Content-Type')), 'application/json')) {
            throw new ApiException(415, 'download_json_required', 'Bitte das Formular auf der Website verwenden.');
        }
        return $this->respond($response, $this->requests->request($args['id'], $request->getParsedBody(), $this->addresses->resolve($request)), 202);
    }

    /** Shows what a link leads to, without confirming. */
    public function link(Request $request, Response $response, array $args): Response
    {
        return $this->respond($response, $this->requests->view($args['token']));
    }

    /** Confirms the address and sends the file. */
    public function redeem(Request $request, Response $response, array $args): Response
    {
        $file = $this->requests->redeem($args['token']);
        return $file === null ? $this->respond($response, ['confirmed' => true]) : $this->file($response, $file);
    }

    /** Sends a freely downloadable file. */
    public function free(Request $request, Response $response, array $args): Response
    {
        return $this->file($response, $this->public->free($args['id']));
    }

    /** Renders the page behind the e-mail link; the token stays in the URL fragment. */
    public function page(Request $request, Response $response): Response
    {
        return $this->view->render($response, 'website/download-confirm', [
            'basePath' => $this->settings['base_path'], 'assetsPath' => $this->settings['base_path'] . $this->settings['assets_path']]);
    }

    private function file(Response $response, array $file): Response
    {
        $fallback = preg_replace('/[^A-Za-z0-9._-]+/', '_', $file['name']) ?: 'download';
        $disposition = 'attachment; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode($file['name']);
        return $response->withHeader('Content-Type', $file['mime'])->withHeader('Content-Length', (string) filesize($file['path']))
            ->withHeader('Content-Disposition', $disposition)->withHeader('X-Content-Type-Options', 'nosniff')
            ->withBody(new Stream(fopen($file['path'], 'rb')));
    }

    private function respond(Response $response, array $data, int $status = 200): Response
    {
        return $this->json->respond($response, ['data' => $data], $status);
    }
}
