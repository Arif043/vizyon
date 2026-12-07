<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Controller;

use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};
use Vizyon\Feature\Appointment\Service\{AppointmentOverview, AppointmentPlan, AppointmentRules, AppointmentTypes, CalendarFeed};
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Shared\Http\JsonResponder;

/** Maps CMS requests of the appointment area to services; every write answers with the fresh state. */
final class AppointmentAdminController
{
    /** Receives identity, appointment services and JSON presentation. */
    public function __construct(private AuthService $auth, private AppointmentOverview $overview, private AppointmentPlan $plan,
        private AppointmentTypes $types, private AppointmentRules $rules, private CalendarFeed $feed, private JsonResponder $json) {}

    /** Returns the complete management state. */
    public function overview(Request $request, Response $response): Response
    {
        return $this->respond($response);
    }

    /** Saves the booking rules of the settings tab. */
    public function saveSettings(Request $request, Response $response): Response
    {
        $this->rules->save($this->auth->requireUser(), $request->getParsedBody());
        return $this->respond($response);
    }

    /** Adds a weekly slot or deletes one. */
    public function slot(Request $request, Response $response, array $args): Response
    {
        $actor = $this->auth->requireUser();
        if (isset($args['id'])) $this->plan->deleteSlot($actor, (int) $args['id']);
        else $this->plan->addSlot($actor, $request->getParsedBody());
        return $this->respond($response);
    }

    /** Blocks a date or one slot on it, or releases a block. */
    public function closure(Request $request, Response $response, array $args): Response
    {
        $actor = $this->auth->requireUser();
        if (isset($args['id'])) $this->plan->deleteClosure($actor, (int) $args['id']);
        else $this->plan->addClosure($actor, $request->getParsedBody());
        return $this->respond($response);
    }

    /** Creates or updates an appointment type. */
    public function saveType(Request $request, Response $response, array $args): Response
    {
        $actor = $this->auth->requireUser();
        if (isset($args['id'])) $this->types->update($actor, (int) $args['id'], $request->getParsedBody());
        else $this->types->create($actor, $request->getParsedBody());
        return $this->respond($response);
    }

    /** Deletes an appointment type with its slots. */
    public function deleteType(Request $request, Response $response, array $args): Response
    {
        $this->types->delete($this->auth->requireUser(), (int) $args['id'], $request->getParsedBody());
        return $this->respond($response);
    }

    /** Creates or replaces the calendar address, or deletes it. */
    public function feed(Request $request, Response $response, array $args): Response
    {
        $actor = $this->auth->requireUser();
        if (($args['action'] ?? '') === 'delete') $this->feed->remove($actor);
        else $this->feed->renew($actor);
        return $this->respond($response);
    }

    private function respond(Response $response): Response
    {
        return $this->json->respond($response, ['data' => $this->overview->view($this->auth->requireUser())]);
    }
}
