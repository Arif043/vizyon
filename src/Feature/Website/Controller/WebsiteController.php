<?php

declare(strict_types=1);

namespace Vizyon\Feature\Website\Controller;

use Vizyon\Feature\Website\Service\{WebsitePageView, WebsiteService};
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpNotFoundException;

/** Handles public website requests after concrete CMS and API routes. */
final class WebsiteController
{
    /** Receives public page resolution, the shared page renderer and deployment paths. */
    public function __construct(private WebsiteService $website, private WebsitePageView $pages, private array $settings) {}

    /** Renders canonical pages or sends real HTTP redirects for language aliases. */
    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $path = substr($request->getUri()->getPath(), strlen($this->settings['base_path']));
        $match = $this->website->resolve($path, $request->getQueryParams());
        if ($match === null) throw new HttpNotFoundException($request);
        if ($match['redirectStatus'] !== null) {
            $query = $request->getUri()->getQuery();
            $target = $this->settings['base_path'] . $match['canonicalPath'] . ($query === '' ? '' : '?' . $query);
            return $response->withStatus(301)->withHeader('Location', $target);
        }
        if (isset($match['station']['redirect'])) {
            return $response->withStatus(303)->withHeader('Location', $match['station']['redirect'])->withHeader('Cache-Control', 'no-store');
        }
        $response = $this->pages->render($response, $match);
        if ($request->getQueryParams()['o'] ?? null) $response = $response->withHeader('Cache-Control', 'no-store')->withHeader('Referrer-Policy', 'same-origin');
        return $response->hasHeader('Cache-Control') ? $response : $response->withHeader('Cache-Control', 'public, no-cache');
    }
}
