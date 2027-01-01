<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Controller;

use Psr\Http\Message\ResponseInterface as Response;
use Vizyon\Shared\View\PhpRenderer;

/** Renders the built-in pages of a sales funnel with the base and asset paths. */
final class SaleView
{
    /** Receives the renderer and the settings. */
    public function __construct(private PhpRenderer $view, private array $settings) {}

    public function page(Response $response, string $part, string $title, array $data): Response
    {
        return $this->view->render($response->withHeader('Cache-Control', 'no-store'), 'website/sale-page', ['part' => $part, 'title' => $title, 'content' => $data,
            'basePath' => $this->settings['base_path'], 'assetsPath' => $this->settings['base_path'] . $this->settings['assets_path']]);
    }

    /** Redirect to a path of this website. */
    public function to(Response $response, string $path): Response
    {
        return $response->withStatus(303)->withHeader('Location', $this->settings['base_path'] . $path)->withHeader('Cache-Control', 'no-store');
    }
}
