<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Controller;

use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};
use Vizyon\Feature\Appointment\Service\{AppointmentOverview, AppointmentRules, AppointmentTeam, AppointmentTypes, OpeningSchedule, StaffFeeds};
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Shared\Http\JsonResponder;

/** Maps CMS requests of the appointment area to services; every write answers with the fresh state. */
final class AppointmentAdminController
{
    /** Receives identity, appointment services and JSON presentation. */
    public function __construct(private AuthService $auth, private AppointmentOverview $overview, private OpeningSchedule $schedule,
        private AppointmentTypes $types, private AppointmentTeam $team, private AppointmentRules $rules, private StaffFeeds $feeds, private JsonResponder $json) {}

    /** Returns the complete management state. */
    public function overview(Request $request, Response $response): Response
    {
        return $this->respond($response);
    }

    /** Replaces the weekly opening hours. */
    public function saveHours(Request $request, Response $response): Response
    {
        $this->schedule->saveHours($this->auth->requireUser(), $request->getParsedBody());
        return $this->respond($response);
    }

    /** Saves the booking rules of the settings tab. */
    public function saveSettings(Request $request, Response $response): Response
    {
        $this->rules->save($this->auth->requireUser(), $request->getParsedBody());
        return $this->respond($response);
    }

    /** Adds or deletes a dated exception. */
    public function exception(Request $request, Response $response, array $args): Response
    {
        $actor = $this->auth->requireUser();
        if (isset($args['id'])) $this->schedule->deleteException($actor, (int) $args['id']);
        else $this->schedule->addException($actor, $request->getParsedBody());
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

    /** Deletes an appointment type. */
    public function deleteType(Request $request, Response $response, array $args): Response
    {
        $this->types->delete($this->auth->requireUser(), (int) $args['id'], $request->getParsedBody());
        return $this->respond($response);
    }

    /** Creates or updates a staff member. */
    public function saveStaff(Request $request, Response $response, array $args): Response
    {
        $actor = $this->auth->requireUser();
        if (isset($args['id'])) $this->team->update($actor, (int) $args['id'], $request->getParsedBody());
        else $this->team->create($actor, $request->getParsedBody());
        return $this->respond($response);
    }

    /** Deletes a staff member with all absences. */
    public function deleteStaff(Request $request, Response $response, array $args): Response
    {
        $this->team->delete($this->auth->requireUser(), (int) $args['id'], $request->getParsedBody());
        return $this->respond($response);
    }

    /** Creates or replaces the calendar address of a staff member, or deletes it. */
    public function feed(Request $request, Response $response, array $args): Response
    {
        $actor = $this->auth->requireUser();
        if (($args['action'] ?? '') === 'delete') $this->feeds->remove($actor, (int) $args['id']);
        else $this->feeds->renew($actor, (int) $args['id']);
        return $this->respond($response);
    }

    /** Adds an absence to a staff member or deletes one. */
    public function absence(Request $request, Response $response, array $args): Response
    {
        $actor = $this->auth->requireUser();
        if (isset($args['absence'])) $this->team->deleteAbsence($actor, (int) $args['absence']);
        else $this->team->addAbsence($actor, (int) $args['id'], $request->getParsedBody());
        return $this->respond($response);
    }

    private function respond(Response $response): Response
    {
        return $this->json->respond($response, ['data' => $this->overview->view($this->auth->requireUser())]);
    }
}
