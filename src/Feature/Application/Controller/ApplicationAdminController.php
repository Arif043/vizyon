<?php

declare(strict_types=1);

namespace Vizyon\Feature\Application\Controller;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Vizyon\Feature\Application\Service\ApplicationAdmin;
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Shared\Http\JsonResponder;

/** Applications in the dashboard: list, status, order value, export and deletion. */
final class ApplicationAdminController
{
    private const STATUSES = ['new' => 'neu', 'scheduled' => 'Gespräch geplant', 'won' => 'gewonnen', 'lost' => 'verloren'];

    /** Receives the signed-in user, the use cases and the responder. */
    public function __construct(private AuthService $auth, private ApplicationAdmin $admin, private JsonResponder $json) {}

    public function listing(Request $request, Response $response): Response
    {
        return $this->respond($response, $this->admin->listing($this->auth->requireUser(), $request->getQueryParams()['funnel'] ?? null));
    }

    public function decide(Request $request, Response $response, array $args): Response
    {
        return $this->respond($response, $this->admin->decide($this->auth->requireUser(), (int) $args['id'], $request->getParsedBody()));
    }

    public function delete(Request $request, Response $response, array $args): Response
    {
        return $this->respond($response, $this->admin->delete($this->auth->requireUser(), (int) $args['id']));
    }

    /** CSV with one row per application; cells that a spreadsheet would run as a formula are quoted as text. */
    public function export(Request $request, Response $response): Response
    {
        $list = $this->admin->listing($this->auth->requireUser(), $request->getQueryParams()['funnel'] ?? null)['applications'];
        $stream = fopen('php://temp', 'r+b');
        $write = static fn (array $row) => fputcsv($stream, array_map(static fn ($cell) => preg_match('/\A[=+\-@\t\r]/', (string) $cell) ? "'$cell" : (string) $cell, $row), ';', '"', '');
        $write(['Eingegangen', 'Name', 'E-Mail', 'Telefon', 'Geeignet', 'Status', 'Auftragswert', 'Gebucht', 'Antworten']);
        foreach ($list as $row) {
            $answers = implode(' | ', array_map(static fn (array $answer) => "{$answer['label']}: {$answer['value']}", $row['answers']));
            $write([$row['createdAt'], $row['name'], $row['email'], $row['phone'], $row['fit'] ? 'ja' : 'nein', self::STATUSES[$row['status']], $row['value'], $row['bookedAt'], $answers]);
        }
        rewind($stream);
        $response->getBody()->write("\xEF\xBB\xBF" . stream_get_contents($stream));
        return $response->withHeader('Content-Type', 'text/csv; charset=utf-8')->withHeader('Content-Disposition', 'attachment; filename="bewerbungen.csv"')
            ->withHeader('Cache-Control', 'no-store')->withHeader('X-Content-Type-Options', 'nosniff');
    }

    private function respond(Response $response, array $data): Response
    {
        return $this->json->respond($response, ['data' => $data]);
    }
}
