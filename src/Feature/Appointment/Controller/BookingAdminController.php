<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Controller;

use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};
use Vizyon\Feature\Appointment\Service\{BookingAdmin, BookingMetrics};
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Shared\Http\JsonResponder;

/** CMS endpoints of the bookings tab; every write is versioned and CSRF-protected by the route. */
final class BookingAdminController
{
    /** Receives the signed-in user, the use cases and JSON rendering. */
    public function __construct(private AuthService $auth, private BookingAdmin $bookings, private BookingMetrics $metrics, private JsonResponder $json) {}

    /** Lists bookings of a range of days with optional filters. */
    public function listing(Request $request, Response $response): Response
    {
        return $this->respond($response, $this->bookings->listing($this->auth->requireUser(), $request->getQueryParams()));
    }

    /** Returns booking counts per status and type for a range of appointment days (statistics area). */
    public function metrics(Request $request, Response $response): Response
    {
        $query = $request->getQueryParams();
        return $this->respond($response, $this->metrics->report($this->auth->requireUser(), $query['from'] ?? null, $query['to'] ?? null));
    }

    /** Returns one booking and the members it could be moved to. */
    public function detail(Request $request, Response $response, array $args): Response
    {
        return $this->respond($response, $this->bookings->detail($this->auth->requireUser(), (int) $args['id']));
    }

    /** Cancels, marks a no-show, restores it, saves the note or assigns another member. */
    public function change(Request $request, Response $response, array $args): Response
    {
        $actor = $this->auth->requireUser();
        return $this->respond($response, $this->bookings->change($actor, (int) $args['id'], $args['action'], $request->getParsedBody()));
    }

    private function respond(Response $response, array $data): Response
    {
        return $this->json->respond($response, ['data' => $data])->withHeader('Cache-Control', 'no-store');
    }
}
