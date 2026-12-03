<?php

declare(strict_types=1);

namespace Vizyon\Feature\Preview\Controller;

use Vizyon\Feature\Auth\Service\{AuthService, RequestIdentity};
use Vizyon\Feature\Preview\Service\PreviewService;
use Vizyon\Feature\Visual\Service\VisualPage;
use Vizyon\Feature\Website\Service\WebsitePageView;
use Vizyon\Shared\Http\{ApiException, JsonResponder};
use Vizyon\Shared\View\PhpRenderer;
use Psr\Http\Message\{ResponseFactoryInterface, ResponseInterface as Response, ServerRequestInterface as Request};

/** Creates previews from editor state and shows them as website pages, only within the editor's session. */
final class PreviewController
{
    /** Receives identity, the preview use case and the shared website renderer. */
    public function __construct(private AuthService $auth, private ?RequestIdentity $identity, private PreviewService $previews,
        private WebsitePageView $pages, private PhpRenderer $view, private ResponseFactoryInterface $responses,
        private JsonResponder $json, private string $basePath, private ?VisualPage $visual = null) {}

    /** Accepts `{target, payload, uploads}` as JSON and answers with the preview URL. */
    public function create(Request $request, Response $response): Response
    {
        if ($this->identity?->bearer()) throw new ApiException(403, 'preview_session_required', 'Vorschauen sind nur in der angemeldeten Verwaltung verfügbar.');
        $token = $this->previews->create($this->auth->requireUser(), $request->getParsedBody());
        return $this->json->respond($response, ['data' => ['url' => $this->basePath . '/admin/preview/' . $token]], 201);
    }

    /**
     * Renders the stored state with a visible preview banner; never cached, indexed or tracked.
     * `?visual=1` renders it for the visual editor's frame instead: fields annotated, no banner.
     */
    public function show(Request $request, Response $response, array $arguments): Response
    {
        $user = $this->auth->currentUser();
        try {
            if ($user === null || $this->identity?->bearer()) throw new ApiException(401, 'login_required', 'Bitte in der Verwaltung anmelden, um diese Vorschau zu sehen.');
            [$document, $match] = $this->previews->open($user, $arguments['token']);
            $response->getBody()->write($this->html($request, $match, $document->overrides()));
            $response = $response->withHeader('Content-Type', 'text/html; charset=utf-8');
        } catch (ApiException $error) {
            $response = $this->view->render($response->withStatus($error->status), 'preview/unavailable', ['message' => $error->getMessage(), 'basePath' => $this->basePath]);
        }
        return $response->withHeader('X-Robots-Tag', 'noindex, nofollow')->withHeader('Referrer-Policy', 'no-referrer');
    }

    private function html(Request $request, array $match, array $overrides): string
    {
        if ($this->visual !== null && ($request->getQueryParams()['visual'] ?? '') === '1') return $this->visual->render($match, $overrides);
        return $this->withBanner((string) $this->pages->render($this->responses->createResponse(), $match, $overrides)->getBody());
    }

    private function withBanner(string $html): string
    {
        $banner = (string) $this->view->render($this->responses->createResponse(), 'preview/banner', ['basePath' => $this->basePath])->getBody();
        $result = preg_replace_callback('~<body\b[^>]*>~i', static fn (array $match): string => $match[0] . $banner, $html, 1, $count);
        return $count === 1 && is_string($result) ? $result : $banner . $html;
    }
}
