<?php

declare(strict_types=1);

namespace Vizyon\Feature\Application\Controller;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Vizyon\Feature\Application\Service\Applications;
use Vizyon\Shared\Http\{ApiException, ClientAddress, JsonResponder};
use Vizyon\Shared\View\PhpRenderer;

/** Sessionless endpoints of applicants: the form, its submission and the built-in application page. */
final class ApplicationPublicController
{
    /** Receives the use cases, address resolution, rendering and the base and asset paths. */
    public function __construct(private Applications $applications, private JsonResponder $json, private ClientAddress $addresses,
        private PhpRenderer $view, private array $settings) {}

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

    /** The built-in page for funnels without a content page for the application. */
    public function page(Request $request, Response $response, array $args): Response
    {
        $form = $this->applications->form($args['id']);
        return $this->view->render($response, 'website/application-page', ['funnelId' => $form['id'], 'title' => $form['title'],
            'basePath' => $this->settings['base_path'], 'assetsPath' => $this->settings['base_path'] . $this->settings['assets_path']]);
    }
}
