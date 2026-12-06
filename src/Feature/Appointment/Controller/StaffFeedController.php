<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Controller;

use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};
use Vizyon\Feature\Appointment\Service\StaffFeeds;

/** Serves the secret calendar of a staff member to calendar apps; errors stay JSON through the API middleware. */
final class StaffFeedController
{
    /** Receives the feed use case. */
    public function __construct(private StaffFeeds $feeds) {}

    /** Returns the iCalendar document of a token. */
    public function calendar(Request $request, Response $response, array $args): Response
    {
        $response->getBody()->write($this->feeds->calendar($args['token']));
        return $response->withHeader('Content-Type', 'text/calendar; charset=utf-8')->withHeader('Content-Disposition', 'inline; filename="termine.ics"')
            ->withHeader('X-Robots-Tag', 'noindex');
    }
}
