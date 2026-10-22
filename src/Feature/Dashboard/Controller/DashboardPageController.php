<?php

declare(strict_types=1);

namespace Vizyon\Feature\Dashboard\Controller;

use Vizyon\Core\Version;
use Vizyon\Shared\View\PhpRenderer;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** Renders the public CMS shell independently of database availability. */
final class DashboardPageController
{
    /** Receives view rendering and base-path configuration. */
    public function __construct(private PhpRenderer $view, private array $settings)
    {
    }

    /** Does not embed protected data; the client requests it after authentication. */
    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->view->render($response->withHeader('Cache-Control', 'no-store'), 'dashboard/index', [
            'basePath' => $this->settings['base_path'],
            'websiteOrigin' => $this->settings['website_origin'],
            'adminPath' => $this->settings['base_path'] . '/admin',
            'assetsPath' => $this->settings['base_path'] . $this->settings['assets_path'],
            'coreVersion' => Version::current() ?? 'unbekannt',
        ]);
    }
}
