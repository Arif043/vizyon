<?php

declare(strict_types=1);

namespace Vizyon\Feature\Email\Controller;

use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Email\Service\{EmailService, SendingService};
use Vizyon\Shared\Http\JsonResponder;

/** Maps dashboard requests to the e-mails and the sending view. */
final class EmailAdminController
{
    /** Receives identity, the use cases and JSON presentation. */
    public function __construct(private AuthService $auth, private EmailService $emails, private SendingService $sending, private JsonResponder $json) {}

    /** Lists the e-mails. */
    public function overview(Request $request, Response $response): Response
    {
        return $this->data($response, $this->emails->overview($this->auth->requireUser()));
    }

    /** Creates or changes an e-mail. */
    public function save(Request $request, Response $response, array $args): Response
    {
        return $this->data($response, $this->emails->save($this->auth->requireUser(), $args['id'] ?? null, $request->getParsedBody()));
    }

    /** Copies an e-mail. */
    public function duplicate(Request $request, Response $response, array $args): Response
    {
        return $this->data($response, $this->emails->duplicate($this->auth->requireUser(), $args['id']));
    }

    /** Deletes an unused e-mail. */
    public function delete(Request $request, Response $response, array $args): Response
    {
        return $this->data($response, $this->emails->delete($this->auth->requireUser(), $args['id'], $request->getParsedBody()));
    }

    /** Renders a preview. */
    public function preview(Request $request, Response $response): Response
    {
        return $this->data($response, $this->emails->preview($this->auth->requireUser(), $request->getParsedBody()));
    }

    /** Shows the outbox and the blocked addresses. */
    public function sending(Request $request, Response $response): Response
    {
        return $this->data($response, $this->sending->overview($this->auth->requireUser(), $request->getQueryParams()['state'] ?? null));
    }

    /** Takes an address off the blocked list. */
    public function unblock(Request $request, Response $response): Response
    {
        return $this->data($response, $this->sending->unblock($this->auth->requireUser(), $request->getParsedBody()));
    }

    private function data(Response $response, array $data): Response { return $this->json->respond($response, ['data' => $data]); }
}
