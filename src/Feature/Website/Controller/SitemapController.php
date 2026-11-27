<?php

declare(strict_types=1);

namespace Vizyon\Feature\Website\Controller;

use Vizyon\Feature\Website\Service\SitemapService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpNotFoundException;

/** Serves sitemap.xml; 404 while no sitemap may exist (no origin, site-wide noindex, nothing indexable). */
final class SitemapController
{
    /** Receives the sitemap use case. */
    public function __construct(private SitemapService $sitemap) {}

    /** Writes the sitemaps.org XML with lastmod where the saved state knows it. */
    public function show(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $sitemap = $this->sitemap->build();
        if (!$sitemap['available']) throw new HttpNotFoundException($request);
        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($sitemap['urls'] as $url) {
            $xml .= '<url><loc>' . htmlspecialchars($url['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc>'
                . ($url['lastmod'] ? '<lastmod>' . htmlspecialchars($url['lastmod'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</lastmod>' : '') . '</url>';
        }
        $response->getBody()->write($xml . '</urlset>');
        return $response->withHeader('Content-Type', 'application/xml; charset=utf-8')->withHeader('Cache-Control', 'public, no-cache');
    }
}
