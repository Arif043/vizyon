<?php

declare(strict_types=1);

namespace Vizyon\Shared\Http;

use InvalidArgumentException;
use Psr\Http\Message\{ResponseInterface, ServerRequestInterface};
use Psr\Http\Server\{MiddlewareInterface, RequestHandlerInterface};

/**
 * Adds browser hardening headers to every response, including errors. Precedence: a header set by
 * the route, then the website project's own headers (website pages only), then the core defaults.
 */
final readonly class SecurityHeadersMiddleware implements MiddlewareInterface
{
    /**
     * The CMS ships only same-origin scripts and stylesheets, no inline styles (scripts style through
     * the CSSOM, which CSP allows); blob:/data: cover image editing and upload previews.
     */
    private const ADMIN_POLICY = "default-src 'self'; script-src 'self'; style-src 'self'; "
        . "img-src 'self' data: blob:; media-src 'self' blob:; font-src 'self' data:; connect-src 'self'; worker-src 'self' blob:; "
        . "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'";

    /** @var array<string, array{string, ?string}> lower-case name => [name, value or null to omit] */
    private array $websiteHeaders;

    /**
     * @param string $basePath deployment base path, to recognise the CMS shell
     * @param array<array-key, mixed> $websiteHeaders unvalidated config/security.php: name => value, null removes a default
     */
    public function __construct(private string $basePath = '', array $websiteHeaders = [])
    {
        $headers = [];
        foreach ($websiteHeaders as $name => $value) {
            if (!is_string($name) || !preg_match('/\A[A-Za-z0-9-]{1,64}\z/', $name)
                || ($value !== null && (!is_string($value) || $value === '' || strlen($value) > 8192 || preg_match('/[^\x20-\x7E]/', $value)))) {
                throw new InvalidArgumentException('config/security.php must map header names to printable ASCII values or null.');
            }
            $headers[strtolower($name)] = [$name, $value];
        }
        $this->websiteHeaders = $headers;
    }

    /** Never replaces a header a route has set deliberately. */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);
        $path = $request->getUri()->getPath();
        $headers = $this->defaults($request, $this->policy($path, $response));
        if ($this->website($path, $response)) $headers = array_replace($headers, $this->websiteHeaders);
        foreach ($headers as [$name, $value]) {
            if ($value !== null && !$response->hasHeader($name)) $response = $response->withHeader($name, $value);
        }
        return $response;
    }

    private function defaults(ServerRequestInterface $request, string $policy): array
    {
        $headers = ['x-content-type-options' => ['X-Content-Type-Options', 'nosniff'], 'x-frame-options' => ['X-Frame-Options', 'SAMEORIGIN'],
            'referrer-policy' => ['Referrer-Policy', 'strict-origin-when-cross-origin'],
            'content-security-policy' => ['Content-Security-Policy', $policy]];
        if ($this->secure($request)) $headers['strict-transport-security'] = ['Strict-Transport-Security', 'max-age=31536000'];
        return $headers;
    }

    /**
     * HTTPS directly or behind a TLS-terminating proxy (X-Forwarded-Proto). A forged header only adds
     * HSTS to the forger's own response, and browsers ignore HSTS received over plain HTTP.
     */
    private function secure(ServerRequestInterface $request): bool
    {
        $forwarded = strtolower(trim(explode(',', $request->getHeaderLine('X-Forwarded-Proto'))[0]));
        return $request->getUri()->getScheme() === 'https' || $forwarded === 'https';
    }

    /** Strict for the CMS and JSON; website templates keep control over their own resources. */
    private function policy(string $path, ResponseInterface $response): string
    {
        if ($this->shell($path)) return self::ADMIN_POLICY;
        if ($this->json($response)) return "default-src 'none'; frame-ancestors 'none'";
        return "frame-ancestors 'self'";
    }

    /** Website scope: pages, previews, media and crawler files; never the CMS shell or its JSON API. */
    private function website(string $path, ResponseInterface $response): bool
    {
        return !$this->shell($path) && !$this->json($response);
    }

    private function shell(string $path): bool
    {
        return in_array($path, [$this->basePath . '/admin', $this->basePath . '/admin/login', $this->basePath . '/admin/register'], true);
    }

    private function json(ResponseInterface $response): bool
    {
        return str_starts_with($response->getHeaderLine('Content-Type'), 'application/json');
    }
}
