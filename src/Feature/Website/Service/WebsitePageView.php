<?php

declare(strict_types=1);

namespace Vizyon\Feature\Website\Service;

use Vizyon\Api\{Content, Dates};
use Vizyon\Feature\Statistics\Service\TrackingTokens;
use Vizyon\Feature\Visual\Model\FieldMarks;
use Vizyon\Shared\View\PhpRenderer;
use Closure;
use Psr\Http\Message\ResponseInterface;

/**
 * Renders one resolved website page for public delivery and for authenticated previews.
 * Overrides (content, generalContent, popup) replace stored documents and suppress tracking.
 * A `marks` override (visual editor) marks section values and leaves popups out.
 */
final class WebsitePageView
{
    /** Receives page resolution, trusted views, deployment paths and optional website integrations. */
    public function __construct(private WebsiteService $website, private PhpRenderer $view, private array $settings,
        private ?TrackingTokens $tracking = null, private ?Closure $readCustomGeneral = null, private ?Closure $popupContext = null) {}

    /** Writes the page template; a non-empty override map marks the render as a preview. */
    public function render(ResponseInterface $response, array $match, array $overrides = []): ResponseInterface
    {
        $page = $this->website->page($match, $overrides['content'] ?? null);
        $data = $page['data'];
        $marks = $overrides['marks'] ?? null;
        $popups = $marks instanceof FieldMarks ? null : $this->popups($match, $overrides['popup'] ?? null);
        if ($popups !== null) $data['popupContext'] = $popups;
        $general = $overrides['generalContent'] ?? ($this->readCustomGeneral === null ? null : ($this->readCustomGeneral)($match['locale']));
        if ($general !== null) $data['generalContent'] = $general;
        $data['content'] = Content::fromPage($data, $data['generalContent'] ?? []);
        if ($marks instanceof FieldMarks) $data['content'] = $data['content']->withMarks($marks);
        $data['postContent'] = Content::fromElements($data['blogPost'] ?? null);
        $data['dates'] = Dates::fromPresentation($data['general']['presentation'] ?? []);
        if ($this->tracking !== null && $overrides === []) $data['analytics'] = $this->analytics($match['canonicalPath']);
        return $this->view->render($response, $page['template'], $data);
    }

    private function popups(array $match, ?array $preview): ?array
    {
        $context = $this->popupContext === null ? null : ($this->popupContext)($match['pageKey'], $match['locale']);
        return $context === null || $preview === null ? $context : [...$context, 'preview' => $preview];
    }

    private function analytics(string $path): array
    {
        return ['token' => $this->tracking->issue($path),
            'endpoint' => $this->settings['base_path'] . '/api/v1/statistics/collect',
            'assetsPath' => $this->settings['base_path'] . $this->settings['assets_path']];
    }
}
