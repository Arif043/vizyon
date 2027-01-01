<?php

declare(strict_types=1);

namespace Vizyon\Feature\Email\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Download\Service\DownloadAccess;
use Vizyon\Feature\Mail\Model\{MailSuppression, OutboxMail};
use Vizyon\Feature\Mail\Service\Suppressions;
use Vizyon\Shared\Http\ApiException;

/** The dashboard's view of sending: the newest e-mails of the outbox and the list of blocked addresses. */
final class SendingService
{
    private const LIMIT = 100;
    private const STATES = ['pending' => [OutboxMail::PENDING, OutboxMail::SENDING], 'sent' => [OutboxMail::SENT], 'failed' => [OutboxMail::FAILED]];

    /** Receives persistence, access rules and the suppression list. */
    public function __construct(private EntityManagerInterface $manager, private DownloadAccess $access, private Suppressions $suppressions) {}

    /** Counts per state, the newest e-mails of one state (or all) and the blocked addresses. */
    public function overview(User $actor, mixed $state): array
    {
        $this->access->require($actor);
        $repository = $this->manager->getRepository(OutboxMail::class);
        $counts = $repository->countByStatus();
        $states = self::STATES[is_string($state) ? $state : ''] ?? null;
        $mails = $repository->findBy($states === null ? [] : ['status' => $states], ['createdAt' => 'DESC'], self::LIMIT);
        return ['counts' => ['pending' => $counts[OutboxMail::PENDING] + $counts[OutboxMail::SENDING], 'sent' => $counts[OutboxMail::SENT], 'failed' => $counts[OutboxMail::FAILED]],
            'mails' => array_map(static fn (OutboxMail $mail) => $mail->overview(), $mails),
            'suppressions' => array_map(static fn (MailSuppression $entry) => $entry->view(),
                $this->manager->getRepository(MailSuppression::class)->findBy([], ['reportedAt' => 'DESC'], self::LIMIT))];
    }

    /** Takes an address off the list, named by its hash (`hash`) or typed in (`email`). */
    public function unblock(User $actor, mixed $input): array
    {
        $this->access->require($actor);
        $hash = is_string($input['hash'] ?? null) ? $input['hash']
            : (is_string($input['email'] ?? null) && trim($input['email']) !== '' ? MailSuppression::hash($input['email']) : '');
        if ($hash === '' || !$this->suppressions->remove($hash)) {
            throw new ApiException(404, 'suppression_not_found', 'Diese Adresse steht nicht auf der Sperrliste.', ['email' => 'Diese Adresse steht nicht auf der Sperrliste.']);
        }
        return $this->overview($actor, null);
    }
}
