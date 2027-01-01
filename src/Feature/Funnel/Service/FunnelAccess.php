<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Vizyon\Feature\Email\Service\MailingAccess;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\General\Service\GeneralService;
use Vizyon\Feature\Mail\Service\MailTransport;
use Vizyon\Shared\Http\ApiException;

/** Decides who manages funnels and whether e-mail links can be sent. */
final class FunnelAccess implements MailingAccess
{
    /** Reads the website languages, the SMTP state and WEBSITE_ORIGIN. */
    public function __construct(private GeneralService $general, private MailTransport $transport, private string $origin) {}

    /** Only accounts that manage the website may see funnels and contacts. */
    public function require(User $actor): void
    {
        if (!$actor->can('manageWebsite')) throw new ApiException(403, 'funnels_forbidden', 'Nur Administratoren können Funnels und Kontakte verwalten.');
    }

    /** Returns the website languages, the default language and whether e-mail links work. */
    public function context(): array
    {
        $policy = $this->general->get()->presentation();
        return ['locales' => $policy['languages'] ?? [], 'defaultLocale' => $policy['language'] ?? null,
            'mail' => ['configured' => $this->transport->configured(), 'origin' => $this->origin !== '']];
    }

    /** True when confirmation e-mails can be sent and carry a working link. */
    public function mailReady(): bool
    {
        return $this->transport->configured() && $this->origin !== '';
    }
}
