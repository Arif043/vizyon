<?php

declare(strict_types=1);

namespace Vizyon\Feature\Visual\Controller;

use Vizyon\Feature\Auth\Service\{AuthService, RequestIdentity};
use Vizyon\Feature\Content\Service\ContentService;
use Vizyon\Feature\Preview\Service\{PageState, PreviewService};
use Vizyon\Feature\Visual\Service\VisualPage;
use Vizyon\Feature\Website\Service\WebsiteService;
use Vizyon\Shared\Http\ApiException;
use Vizyon\Shared\View\PhpRenderer;
use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};

/** Shows a saved page (or a hidden page's saved state) inside the visual editor's frame, only to people who may edit its sections. */
final class VisualController
{
    /** Receives identity, the content access policy, page resolution and the annotated renderer. */
    public function __construct(private AuthService $auth, private ?RequestIdentity $identity, private ContentService $content,
        private WebsiteService $website, private PageState $state, private VisualPage $visual, private PhpRenderer $view, private string $basePath) {}

    /** `GET /admin/visual/{key}?locale=…`: never cached, indexed or tracked. */
    public function show(Request $request, Response $response, array $arguments): Response
    {
        try {
            [$match, $content] = $this->page($arguments['key'], $request->getQueryParams()['locale'] ?? null);
            $html = $this->visual->render($match, ['content' => $content]);
            $response->getBody()->write($html);
            $response = $response->withHeader('Content-Type', 'text/html; charset=utf-8');
        } catch (ApiException $error) {
            $response = $this->view->render($response->withStatus($error->status), 'preview/unavailable', ['message' => $error->getMessage(), 'basePath' => $this->basePath]);
        }
        return $response->withHeader('Cache-Control', 'no-store')->withHeader('X-Robots-Tag', 'noindex, nofollow')->withHeader('Referrer-Policy', 'no-referrer');
    }

    /** @return array{array, array} route match and the page state to show */
    private function page(string $key, mixed $locale): array
    {
        $user = $this->auth->currentUser();
        if ($user === null || $this->identity?->bearer()) throw new ApiException(401, 'login_required', 'Bitte in der Verwaltung anmelden, um diese Seite visuell zu bearbeiten.');
        $detail = $this->content->detail($user, $key, is_string($locale) ? $locale : null);
        if (!$detail['canEdit']) throw new ApiException(403, 'content_forbidden', 'Dein Zugang oder die gewählte Seitensprache erlaubt kein Bearbeiten dieser Seite.');
        $match = $this->website->match($detail['key'], $detail['locale']) ?? throw PreviewService::unavailable();
        return [$match, $this->state->current($detail['key'], $detail['locale'])];
    }
}
