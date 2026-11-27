<?php

declare(strict_types=1);

namespace Vizyon\Shared\Http;

use Psr\Http\Message\{ResponseInterface, ServerRequestInterface};
use Psr\Http\Server\{MiddlewareInterface, RequestHandlerInterface};

/** Adds browser hardening headers to every response, including errors; explicit route headers win. */
final readonly class SecurityHeadersMiddleware implements MiddlewareInterface
{
    /** The CMS ships only same-origin scripts; blob:/data: cover image editing and upload previews. */
    private const ADMIN_POLICY = "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; "
        . "img-src 'self' data: blob:; media-src 'self' blob:; font-src 'self' data:; connect-src 'self'; worker-src 'self' blob:; "
        . "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'";

    /** Receives the deployment base path to recognise the CMS shell. */
    public function __construct(private string $basePath = '') {}

    /** Never replaces a header a route has set deliberately. */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);
        $headers = ['X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Content-Security-Policy' => $this->policy($request->getUri()->getPath(), $response)];
        if ($request->getUri()->getScheme() === 'https') $headers['Strict-Transport-Security'] = 'max-age=31536000';
        foreach ($headers as $name => $value) {
            if (!$response->hasHeader($name)) $response = $response->withHeader($name, $value);
        }
        return $response;
    }

    /** Strict for the CMS and JSON; website templates keep control over their own resources. */
    private function policy(string $path, ResponseInterface $response): string
    {
        if (in_array($path, [$this->basePath . '/admin', $this->basePath . '/admin/login', $this->basePath . '/admin/register'], true)) {
            return self::ADMIN_POLICY;
        }
        if (str_starts_with($response->getHeaderLine('Content-Type'), 'application/json')) return "default-src 'none'; frame-ancestors 'none'";
        return "frame-ancestors 'self'";
    }
}
