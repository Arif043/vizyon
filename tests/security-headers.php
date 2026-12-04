<?php

declare(strict_types=1);

use Psr\Http\Message\{ResponseInterface, ServerRequestInterface};
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Factory\{ResponseFactory, ServerRequestFactory};
use Vizyon\Shared\Http\SecurityHeadersMiddleware;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';

/** Runs the middleware for one request and returns the response headers. */
function securedResponse(string $uri, array $headers = [], array $website = []): ResponseInterface
{
    $request = (new ServerRequestFactory())->createServerRequest('GET', $uri);
    foreach ($headers as $name => $value) $request = $request->withHeader($name, $value);
    $handler = new class implements RequestHandlerInterface {
        public function handle(ServerRequestInterface $request): ResponseInterface { return (new ResponseFactory())->createResponse(); }
    };
    return (new SecurityHeadersMiddleware('', $website))->process($request, $handler);
}

$admin = securedResponse('https://cms.example/admin');
authCheck(!str_contains($admin->getHeaderLine('Content-Security-Policy'), 'unsafe-inline'), 'The CMS shell allows no inline styles.');
authCheck(str_contains($admin->getHeaderLine('Content-Security-Policy'), "style-src 'self'"), 'The CMS shell loads its own stylesheets.');
authCheck($admin->getHeaderLine('Strict-Transport-Security') === 'max-age=31536000', 'HTTPS responses carry HSTS.');
authCheck(securedResponse('http://cms.example/admin')->getHeaderLine('Strict-Transport-Security') === '', 'Plain HTTP carries no HSTS.');
$proxied = securedResponse('http://cms.example/', ['X-Forwarded-Proto' => 'HTTPS, http']);
authCheck($proxied->getHeaderLine('Strict-Transport-Security') === 'max-age=31536000', 'HTTPS ended at a proxy still carries HSTS.');
$own = securedResponse('http://cms.example/', [], ['Strict-Transport-Security' => 'max-age=63072000; includeSubDomains']);
authCheck($own->getHeaderLine('Strict-Transport-Security') === 'max-age=63072000; includeSubDomains', 'The website may set its own HSTS.');
echo "Security headers: no inline styles in the CMS, HSTS over HTTPS and behind proxies passed.\n";
