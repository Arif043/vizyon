<?php

declare(strict_types=1);

namespace Vizyon\Feature\Website\Controller;

use Psr\Http\Message\{ResponseFactoryInterface, ResponseInterface, ServerRequestInterface};
use Slim\Interfaces\ErrorHandlerInterface;
use Throwable;
use Vizyon\Feature\Localization\Model\WebsitePath;
use Vizyon\Shared\Http\{ApiException, ApiExceptionMiddleware};
use Vizyon\Shared\View\PhpRenderer;

/** Renders public HTML errors without loading website settings, templates or content. */
final readonly class WebsiteErrorHandler implements ErrorHandlerInterface
{
    private const MESSAGES = [
        404 => ['Seite nicht gefunden', 'Die Seite wurde möglicherweise verschoben oder entfernt.'],
        405 => ['Anfrage nicht erlaubt', 'Die Seite unterstützt diese Art von Anfrage nicht.'],
        500 => ['Die Seite konnte nicht geladen werden', 'Bitte versuche es in ein paar Minuten erneut.'],
        503 => ['Website vorübergehend nicht verfügbar', 'Bitte versuche es in ein paar Minuten erneut.'],
    ];

    /** Receives the existing Slim handler and a renderer limited to core templates. */
    public function __construct(private ErrorHandlerInterface $fallback, private ResponseFactoryInterface $responses,
        private ApiExceptionMiddleware $apiErrors, private PhpRenderer $view, private string $basePath, private string $assetsPath)
    {
    }

    /** Keeps Slim logging and HTTP metadata while replacing the body of public errors. */
    public function __invoke(ServerRequestInterface $request, Throwable $exception, bool $displayErrorDetails,
        bool $logErrors, bool $logErrorDetails): ResponseInterface
    {
        $website = $this->isWebsitePath($request->getUri()->getPath());
        $fallback = $website && $exception instanceof ApiException ? $this->apiErrors->respond($exception)
            : ($this->fallback)($request, $exception, $displayErrorDetails, $logErrors, $logErrorDetails);
        $status = $fallback->getStatusCode();
        if (!$website || !isset(self::MESSAGES[$status])) return $fallback;

        $response = $this->responses->createResponse($status, $fallback->getReasonPhrase());
        if ($fallback->hasHeader('Allow')) $response = $response->withHeader('Allow', $fallback->getHeader('Allow'));
        return $this->render($request, $response);
    }

    private function isWebsitePath(string $path): bool
    {
        if ($path !== $this->basePath && !str_starts_with($path, $this->basePath . '/')) return false;
        $relative = rawurldecode(substr($path, strlen($this->basePath)));
        return !WebsitePath::reserved($relative) && !in_array(strtolower($relative), ['/robots.txt', '/sitemap.xml'], true);
    }

    private function render(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $response = $response->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Robots-Tag', 'noindex')->withHeader('Content-Type', 'text/html; charset=utf-8');
        if ($request->getMethod() === 'HEAD') return $response;

        $status = $response->getStatusCode();
        [$title, $message] = self::MESSAGES[$status];
        $retryUrl = $status >= 500 && $request->getMethod() === 'GET' ? '?' . $request->getUri()->getQuery() : null;
        return $this->view->render($response, 'errors/website', [
            'status' => $status, 'title' => $title, 'message' => $message, 'retryUrl' => $retryUrl,
            'homeUrl' => $this->basePath . '/', 'assetsPath' => $this->basePath . $this->assetsPath,
        ]);
    }
}
