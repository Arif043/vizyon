<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Controller;

use Vizyon\Feature\Auth\Model\Credentials;
use Vizyon\Feature\Auth\Service\AccountService;
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Shared\Http\JsonResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** Exposes session-based authentication without embedding business rules. */
final class AuthController
{
    /** Receives identity workflows and HTTP rendering dependencies. */
    public function __construct(private AuthService $auth, private AccountService $accounts, private JsonResponder $json,
        private \Vizyon\Feature\Auth\Service\PrefixSetup $prefixSetup,
        private \Vizyon\Feature\General\Service\GeneralService $general)
    {
    }

    /** Returns current identity and a CSRF token, including before login. */
    public function session(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $user = $this->auth->currentUser();
        return $this->json->respond($response, ['data' => [
            'user' => $user?->toArray(), 'csrfToken' => $this->auth->csrfToken(),
            'onboardingRequired' => $user?->isAdmin() && $this->general->requiresSetup(),
            'registration' => [...$this->accounts->registrationStatus(), ...$this->prefixSetup->status()],
        ]]);
    }

    /** Creates the installation's first administrator without auto-login. */
    public function setup(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $credentials = Credentials::fromInput($request->getParsedBody(), true);
        $user = $this->prefixSetup->setup($credentials, $request->getParsedBody());

        return $this->json->respond($response, ['data' => $user->toArray()], 201);
    }

    /** Authenticates and returns a newly rotated CSRF token. */
    public function login(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $user = $this->auth->login(Credentials::fromInput($request->getParsedBody()));

        return $this->json->respond($response, ['data' => [
            'user' => $user->toArray(), 'csrfToken' => $this->auth->csrfToken(),
            'onboardingRequired' => $user->isAdmin() && $this->general->requiresSetup(),
        ]]);
    }

    /** Clears authentication; the client receives a new anonymous token. */
    public function logout(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $this->auth->logout();

        return $this->json->respond($response, ['data' => ['csrfToken' => $this->auth->csrfToken()]]);
    }
}
