<?php

declare(strict_types=1);

namespace Vizyon\Feature\ApiAccess\Middleware;

use Psr\Http\Message\{ResponseFactoryInterface, ResponseInterface, ServerRequestInterface};
use Psr\Http\Server\{MiddlewareInterface, RequestHandlerInterface};
use Vizyon\Feature\Auth\Service\RequestIdentity;
use Vizyon\Shared\Http\{ApiException, JsonResponder};

/** Selects Bearer authentication explicitly, without opening or modifying cookie sessions. */
final class BearerAuthentication implements MiddlewareInterface
{
    /** Receives request-local identity state, token verification and safe JSON rendering. */
    public function __construct(private \Closure $tokens, private RequestIdentity $identity, private JsonResponder $json,
        private ResponseFactoryInterface $responses, private array $settings) {}
    /** Always clears verified state, including on errors and reused application instances. */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $this->identity->clear();
        if (!$request->hasHeader('Authorization')) return $handler->handle($request);
        try {
            $this->validateRoute($request);
            $headers = $request->getHeader('Authorization');
            if (count($headers) !== 1 || !preg_match('/\ABearer (vzy_[a-f0-9]{32}\.[a-f0-9]{64})\z/i', $headers[0], $match)) throw new ApiException(401, 'invalid_api_token', 'Bitte einen gültigen Bearer-Token im Authorization-Header verwenden.');
            $this->identity->set(($this->tokens)()->authenticate($match[1]));
            return $handler->handle($request)->withHeader('Cache-Control', 'no-store')->withHeader('Pragma', 'no-cache');
        } catch (ApiException $error) {
            return $this->json->respond($this->responses->createResponse(), ['error' => ['code' => $error->errorCode, 'message' => $error->getMessage()]], $error->status)
                ->withHeader('WWW-Authenticate', 'Bearer realm="Vizyon"')->withHeader('Cache-Control', 'no-store');
        } finally { $this->identity->clear(); }
    }
    private function validateRoute(ServerRequestInterface $request): void
    {
        $path = $request->getUri()->getPath(); $base = $this->settings['base_path'];
        if (!str_starts_with($path, $base . '/api/v1/admin/') && !str_starts_with($path, $base . '/api/v1/posts/')
            && !in_array($path, [$base . '/api/v1/dashboard', $base . '/api/v1/blogs', $base . '/api/v1/posts'], true)) {
            throw new ApiException(401, 'bearer_route_unsupported', 'Hier ist keine Anmeldung per API-Token möglich.');
        }
        $local = in_array($request->getServerParams()['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
            && in_array($request->getUri()->getHost(), ['localhost', '127.0.0.1', '[::1]', '::1'], true);
        if ($request->getUri()->getScheme() !== 'https' && !$local) throw new ApiException(400, 'api_https_required', 'API-Tokens dürfen nur über HTTPS verwendet werden.');
    }
}
