<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Controller;

use Vizyon\Feature\Auth\Model\Credentials;
use Vizyon\Feature\Auth\Model\FullName;
use Vizyon\Feature\Auth\Model\UserGroup;
use Vizyon\Feature\Auth\Service\UserManagementService;
use Vizyon\Shared\Http\ApiException;
use Vizyon\Feature\Auth\Service\AccountService;
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Shared\Http\JsonResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** Provides the initial administrator-only user-provisioning endpoint. */
final class UserController
{
    /** Receives account provisioning, authentication and response rendering. */
    public function __construct(private AccountService $accounts, private AuthService $auth,
        private JsonResponder $json, private UserManagementService $users)
    {
    }

    /** Creates an account with an administrator-selected group. */
    public function create(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $user = $this->accounts->create(
            Credentials::fromInput($request->getParsedBody(), true), $this->auth->requireUser(),
            UserGroup::fromInput($request->getParsedBody(), true),
        );

        return $this->json->respond($response, ['data' => $user->toArray()], 201);
    }

    /** Returns the paginated account list for administrators. */
    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $page = filter_var($request->getQueryParams()['page'] ?? 1, FILTER_VALIDATE_INT);
        if ($page === false) {
            throw new ApiException(422, 'invalid_page', 'Ungültige Seitennummer.');
        }

        return $this->json->respond($response, ['data' => $this->users->listing($this->auth->requireUser(), $page)]);
    }

    /** Changes one membership while preserving the last administrator. */
    public function assign(ServerRequestInterface $request, ResponseInterface $response, array $arguments): ResponseInterface
    {
        $user = $this->users->assign($this->auth->requireUser(), (int) $arguments['id'],
            UserGroup::fromInput($request->getParsedBody()));

        return $this->json->respond($response, ['data' => $user->toArray()]);
    }

    /** Validates the name and group for one atomic administrator edit. */
    public function update(ServerRequestInterface $request, ResponseInterface $response, array $arguments): ResponseInterface
    {
        $user = $this->users->update($this->auth->requireUser(), (int) $arguments['id'],
            FullName::fromInput($request->getParsedBody()), UserGroup::fromInput($request->getParsedBody()));

        return $this->json->respond($response, ['data' => $user->toArray()]);
    }

    /** Deletes the selected account only after service authorization. */
    public function delete(ServerRequestInterface $request, ResponseInterface $response, array $arguments): ResponseInterface
    {
        $this->users->delete($this->auth->requireUser(), (int) $arguments['id']);

        return $this->json->respond($response, ['data' => ['deleted' => true]]);
    }
}
