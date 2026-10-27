<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Controller;

use Psr\Http\Message\{ResponseInterface, ServerRequestInterface};
use Vizyon\Feature\Auth\Model\{PasswordChangeInput, User};
use Vizyon\Feature\Auth\Service\{AuthService, PasswordChangeService};
use Vizyon\Shared\Http\JsonResponder;
use Vizyon\Shared\Http\ApiException;

/** Maps self-service and administrator password requests to one credential workflow. */
final readonly class PasswordController
{
    /** Receives identity, the password use case and JSON rendering. */
    public function __construct(private AuthService $auth, private PasswordChangeService $passwords, private JsonResponder $json) {}

    /** Changes only the authenticated user's password, never a caller-supplied identity. */
    public function own(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->auth->requireUser();
        return $this->save($request, $response, $actor, (int) $actor->getId());
    }

    /** Applies administrator authorization in both routing and the service. */
    public function reset(ServerRequestInterface $request, ResponseInterface $response, array $arguments): ResponseInterface
    {
        return $this->save($request, $response, $this->auth->requireUser(), (int) $arguments['id']);
    }

    private function save(ServerRequestInterface $request, ResponseInterface $response, User $actor, int $id): ResponseInterface
    {
        if ($request->getUploadedFiles()) throw new ApiException(422, 'invalid_password_change', 'Bitte nur Passwortfelder ohne Dateien übermitteln.');
        $self = $actor->getId() === $id;
        $input = PasswordChangeInput::fromInput($request->getParsedBody(), $self);
        $user = $this->passwords->change($actor, $id, $input);
        return $this->json->respond($response, ['data' => ['changed' => true, 'userId' => $user->getId(),
            'csrfToken' => $self ? $this->auth->refreshPasswordSession($user) : null]]);
    }
}
