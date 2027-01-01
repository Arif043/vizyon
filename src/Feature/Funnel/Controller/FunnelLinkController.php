<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Controller;

use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};
use Vizyon\Feature\Funnel\Service\FunnelLinkClicks;
use Vizyon\Shared\Http\ClientAddress;

/** The public, sessionless address of a tracked link in an e-mail. */
final class FunnelLinkController
{
    /** Receives the use case and address resolution. */
    public function __construct(private FunnelLinkClicks $clicks, private ClientAddress $addresses) {}

    /** Redirects to the stored target; HEAD requests, as some mail scanners send them, are not counted. */
    public function follow(Request $request, Response $response, array $args): Response
    {
        $target = $this->clicks->follow($args['funnel'], $args['link'], $this->addresses->resolve($request), $request->getMethod() === 'GET');
        return $response->withStatus(302)->withHeader('Location', $target);
    }
}
