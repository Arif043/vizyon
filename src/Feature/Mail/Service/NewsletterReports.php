<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Service;

use Vizyon\Feature\Mail\Model\{AutomationFlow, NewsletterReport};

/**
 * The numbers an external newsletter service keeps about its own automations. Vizyon's features know only this
 * interface; which provider stands behind it is decided in the Mail feature's dependencies.
 */
interface NewsletterReports
{
    /** True when the service is set up for reports. */
    public function configured(): bool;

    /**
     * Automations with `status`, `started`, `inProgress`, `completed`, `failed`; throws NewsletterFailed.
     * @return list<NewsletterReport>
     */
    public function automations(): array;

    /** Trigger and e-mails, in sending order, of one automation from automations(); throws NewsletterFailed. */
    public function flow(string $automationId): AutomationFlow;

    /**
     * E-mails sent by automations with `sent`, `delivered`, `bounced`, `opened`, `clicked`, `unsubscribed`; throws NewsletterFailed.
     * @return list<NewsletterReport>
     */
    public function mails(): array;

    /**
     * The tags that exist in the service; each has an id and a name and no numbers. Throws NewsletterFailed.
     * @return list<NewsletterReport>
     */
    public function tags(): array;
}
