<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Controller;

use InvalidArgumentException;
use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};
use Vizyon\Feature\Mail\Service\{DeliveryFeedback, Suppressions};
use Vizyon\Shared\Http\{ApiException, JsonResponder};

/** The address a sending service reports bounces, complaints and unsubscribes to; protected by a secret in the URL. */
final class MailFeedbackController
{
    private const MAX_BYTES = 1048576;

    /** Receives the translator of the configured service, the list and the secret from MAIL_FEEDBACK_TOKEN. */
    public function __construct(private DeliveryFeedback $feedback, private Suppressions $suppressions, private JsonResponder $json,
        #[\SensitiveParameter] private string $token) {}

    /** Records the reported events; without a configured secret the address does not exist. */
    public function receive(Request $request, Response $response, array $args): Response
    {
        if ($this->token === '' || !hash_equals($this->token, (string) $args['token'])) throw new ApiException(404, 'not_found', 'Nicht gefunden.');
        $body = (string) $request->getBody();
        if (strlen($body) > self::MAX_BYTES) throw new ApiException(413, 'feedback_too_large', 'Die Meldung ist zu groß.');
        try {
            $events = $this->feedback->events($body);
        } catch (InvalidArgumentException) {
            throw new ApiException(422, 'feedback_invalid', 'Die Meldung hat nicht das erwartete Format.');
        }
        return $this->json->respond($response, ['data' => ['recorded' => $this->suppressions->record(...$events)]]);
    }
}
