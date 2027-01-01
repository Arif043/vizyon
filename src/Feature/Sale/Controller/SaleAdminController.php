<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Controller;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Sale\Service\SaleAdmin;
use Vizyon\Shared\Http\JsonResponder;

/** Management endpoints for products and orders. */
final class SaleAdminController
{
    /** Receives the signed-in user, the use cases and JSON rendering. */
    public function __construct(private AuthService $auth, private SaleAdmin $admin, private JsonResponder $json) {}

    public function save(Request $request, Response $response, array $args): Response
    {
        $id = isset($args['id']) ? (int) $args['id'] : null;
        return $this->json->respond($response, ['data' => $this->admin->save($this->auth->requireUser(), $id, $request->getParsedBody())], $id === null ? 201 : 200);
    }

    public function delete(Request $request, Response $response, array $args): Response
    {
        return $this->json->respond($response, ['data' => $this->admin->delete($this->auth->requireUser(), (int) $args['id'])]);
    }

    public function orders(Request $request, Response $response): Response
    {
        return $this->json->respond($response, ['data' => $this->admin->orders($this->auth->requireUser(), $request->getQueryParams()['funnel'] ?? '')]);
    }

    public function export(Request $request, Response $response): Response
    {
        $response->getBody()->write($this->admin->export($this->auth->requireUser(), $request->getQueryParams()['funnel'] ?? ''));
        return $response->withHeader('Content-Type', 'text/csv; charset=utf-8')->withHeader('Content-Disposition', 'attachment; filename="bestellungen.csv"')
            ->withHeader('Cache-Control', 'no-store');
    }
}
