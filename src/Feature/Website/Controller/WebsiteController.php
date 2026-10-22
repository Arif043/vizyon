<?php

declare(strict_types=1);

namespace Vizyon\Feature\Website\Controller;

use Vizyon\Api\Content;
use Vizyon\Feature\Website\Service\WebsiteService;
use Vizyon\Feature\Statistics\Service\TrackingTokens;
use Vizyon\Shared\View\PhpRenderer;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpNotFoundException;

/** Handles public website requests after concrete CMS and API routes. */
final class WebsiteController
{
    /** Receives public page resolution, trusted views and deployment paths. */
    public function __construct(private WebsiteService $website, private PhpRenderer $view, private array $settings, private ?TrackingTokens $tracking = null,
        private ?\Closure $readCustomGeneral = null, private ?\Closure $popupContext = null) {}

    /** Exposes canonical URLs without loading website content or guessing a public hostname. */
    public function sitemap(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        if (($urls = $this->website->sitemap()) === []) throw new HttpNotFoundException($request);
        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($urls as $url) $xml .= '<url><loc>' . htmlspecialchars($url, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc></url>';
        $response->getBody()->write($xml . '</urlset>');
        return $response->withHeader('Content-Type', 'application/xml; charset=utf-8');
    }

    /** Renders canonical pages or sends real HTTP redirects for language aliases. */
    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $path = substr($request->getUri()->getPath(), strlen($this->settings['base_path']));
        $match = $this->website->resolve($path);
        if ($match === null) throw new HttpNotFoundException($request);
        if ($match['redirectStatus'] !== null) {
            $query = $request->getUri()->getQuery();
            $target = $this->settings['base_path'] . $match['canonicalPath'] . ($query === '' ? '' : '?' . $query);
            return $response->withStatus(301)->withHeader('Location', $target);
        }
        $page = $this->website->page($match);
        if ($this->popupContext !== null) $page['data']['popupContext'] = ($this->popupContext)($match['pageKey'], $match['locale']);
        if ($this->readCustomGeneral !== null) $page['data']['generalContent'] = ($this->readCustomGeneral)($match['locale']);
        $page['data']['content'] = Content::fromPage($page['data'], $page['data']['generalContent'] ?? []);
        $page['data']['postContent'] = Content::fromElements($page['data']['blogPost'] ?? null);
        if ($this->tracking !== null) $page['data']['analytics'] = [
            'token' => $this->tracking->issue($match['canonicalPath']),
            'endpoint' => $this->settings['base_path'] . '/api/v1/statistics/collect',
            'assetsPath' => $this->settings['base_path'] . $this->settings['assets_path'],
        ];
        $response = $this->view->render($response, $page['template'], $page['data']);
        return $response->hasHeader('Cache-Control') ? $response : $response->withHeader('Cache-Control', 'public, no-cache');
    }
}
