<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Controller;

use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};
use Vizyon\Feature\Appointment\Service\{BookingCancellation, BookingService, PublicAppointments};
use Vizyon\Shared\Http\{ApiException, ClientAddress, JsonResponder};
use Vizyon\Shared\View\PhpRenderer;

/** Sessionless visitor endpoints; every answer is no-store and shows no other booking. */
final class AppointmentPublicController
{
    /** Receives the public use cases, address resolution and rendering. */
    public function __construct(private PublicAppointments $appointments, private BookingService $bookings, private BookingCancellation $cancellation,
        private JsonResponder $json, private ClientAddress $addresses, private PhpRenderer $view, private array $settings) {}

    /** Lists bookable appointment types in a website language. */
    public function services(Request $request, Response $response): Response
    {
        $locale = $request->getQueryParams()['locale'] ?? '';
        $services = $this->appointments->services(is_string($locale) ? $locale : '');
        return $this->respond($response, ['services' => $services, 'timezone' => $this->appointments->context()['timezone']]);
    }

    /** Lists free starts per day for one type. */
    public function slots(Request $request, Response $response): Response
    {
        $query = $request->getQueryParams();
        return $this->respond($response, $this->appointments->slots($query['service'] ?? null, $query['from'] ?? null, $query['to'] ?? null));
    }

    /** Books a slot; only JSON bodies are accepted, so plain cross-site forms cannot book. */
    public function book(Request $request, Response $response): Response
    {
        if (!str_starts_with(strtolower($request->getHeaderLine('Content-Type')), 'application/json')) {
            throw new ApiException(415, 'appointment_json_required', 'Bitte die Buchung über das Formular senden.');
        }
        return $this->respond($response, $this->bookings->book($request->getParsedBody(), $this->addresses->resolve($request)), 201);
    }

    /** Shows a booking for its cancel token without changing it. */
    public function cancellation(Request $request, Response $response, array $args): Response
    {
        return $this->respond($response, $this->cancellation->view($args['token']));
    }

    /** Cancels a booking for its cancel token. */
    public function cancel(Request $request, Response $response, array $args): Response
    {
        return $this->respond($response, $this->cancellation->cancel($args['token']));
    }

    /** Renders the cancel page; the token stays in the URL fragment and never reaches server logs. */
    public function page(Request $request, Response $response): Response
    {
        return $this->view->render($response, 'website/appointment-cancel', [
            'basePath' => $this->settings['base_path'], 'assetsPath' => $this->settings['base_path'] . $this->settings['assets_path']]);
    }

    private function respond(Response $response, array $data, int $status = 200): Response
    {
        return $this->json->respond($response, ['data' => $data], $status);
    }
}
