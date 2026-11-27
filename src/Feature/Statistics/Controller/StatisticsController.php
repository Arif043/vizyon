<?php

declare(strict_types=1);

namespace Vizyon\Feature\Statistics\Controller;

use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Statistics\Service\{StatisticsService, TrackingTokens};
use Vizyon\Shared\Http\{ApiException, ClientAddress, JsonResponder};
use Vizyon\Shared\RateLimit\{RateLimitExceeded, RateLimiter};

/** Separates signed public collection from authenticated installation-wide reporting. */
final class StatisticsController
{
    /** Receives application services and an isolated collection budget. */
    public function __construct(private StatisticsService $statistics, private AuthService $auth, private JsonResponder $json,
        private TrackingTokens $tokens, private RateLimiter $limiter, private ClientAddress $addresses) {}
    /** Does not start sessions or set tracking cookies. */
    public function collect(Request $request, Response $response): Response
    {
        $this->sameOrigin($request);
        if ($request->getHeaderLine('Sec-GPC') === '1' || $request->getHeaderLine('DNT') === '1') return $response->withStatus(204);
        if (strtolower(trim(explode(';', $request->getHeaderLine('Content-Type'))[0])) !== 'application/json'
            || $request->getBody()->getSize() > 4096 || $request->getUploadedFiles()) throw new ApiException(422, 'invalid_measurement', 'Ungültige Statistik-Anfrage.');
        $input = \Vizyon\Feature\Statistics\Model\Measurement::fromInput($request->getParsedBody());
        $this->tokens->path($input->token);
        $client = $this->tokens->visitKey('rate:' . ClientAddress::normalize($this->addresses->resolve($request)) . ':' . gmdate('Y-m-d'));
        try { $this->limiter->consume($client); }
        catch (RateLimitExceeded) { throw new ApiException(429, 'statistics_rate_limit', 'Bitte eine Minute warten und erneut versuchen.'); }
        $this->statistics->record($request->getParsedBody(), $client);
        return $response->withStatus(204)->withHeader('Cache-Control', 'no-store');
    }
    /** Only administrators may inspect installation-wide aggregate statistics. */
    public function report(Request $request, Response $response): Response
    {
        $this->auth->requireUser(); $query = $request->getQueryParams();
        foreach (['from', 'to'] as $name) if (isset($query[$name]) && (!is_string($query[$name]) || strlen($query[$name]) > 10)) throw new ApiException(422, 'invalid_statistics_date', 'Bitte ein gültiges Datum wählen.');
        return $this->json->respond($response, ['data' => $this->statistics->report($query['from'] ?? null, $query['to'] ?? null)]);
    }
    private function sameOrigin(Request $request): void
    {
        $origin = $request->getHeaderLine('Origin'); $uri = $request->getUri();
        $expected = $uri->getScheme() . '://' . $uri->getHost() . ($uri->getPort() === null ? '' : ':' . $uri->getPort());
        if ($request->getHeaderLine('Sec-Fetch-Site') === 'cross-site' || ($origin !== '' && strtolower($origin) !== strtolower($expected))) {
            throw new ApiException(403, 'statistics_origin_forbidden', 'Diese Statistik-Anfrage stammt nicht von dieser Website.');
        }
    }
}
