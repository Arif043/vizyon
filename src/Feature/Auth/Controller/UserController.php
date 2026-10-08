<?php

declare(strict_types=1);

namespace App\Feature\Auth\Controller;

use App\Feature\Auth\Model\Credentials;
use App\Feature\Auth\Service\AccountService;
use App\Feature\Auth\Service\AuthService;
use App\Shared\Http\JsonResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** Provides the initial administrator-only user-provisioning endpoint. */
final class UserController
{
    /** Receives account provisioning, authentication and response rendering. */
    public function __construct(private AccountService $accounts, private AuthService $auth, private JsonResponder $json)
    {
    }

    /** Creates a non-administrator account from validated input. */
    public function create(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $user = $this->accounts->create(
            Credentials::fromInput($request->getParsedBody(), true), $this->auth->requireUser(),
        );

        return $this->json->respond($response, ['data' => $user->toArray()], 201);
    }
}
