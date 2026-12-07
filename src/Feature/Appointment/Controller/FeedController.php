<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Controller;

use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};
use Vizyon\Feature\Appointment\Service\CalendarFeed;

/** Serves the secret calendar of all bookings to calendar apps; errors stay JSON through the API middleware. */
final class FeedController
{
    /** Receives the feed use case. */
    public function __construct(private CalendarFeed $feeds) {}

    /** Returns the iCalendar document of a token. */
    public function calendar(Request $request, Response $response, array $args): Response
    {
        $response->getBody()->write($this->feeds->calendar($args['token']));
        return $response->withHeader('Content-Type', 'text/calendar; charset=utf-8')->withHeader('Content-Disposition', 'inline; filename="termine.ics"')
            ->withHeader('X-Robots-Tag', 'noindex');
    }
}
