<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Service;

/**
 * An external newsletter service that keeps its own list of contacts. Vizyon's features know only this
 * interface; which provider stands behind it is decided in the Mail feature's dependencies.
 */
interface NewsletterGateway
{
    /** The provider's name as the dashboard shows it. */
    public function name(): string;

    /** True when the service is set up; otherwise nothing is transferred. */
    public function configured(): bool;

    /** True when the service can take named tags per contact; some need further setup for that. */
    public function tagsAvailable(): bool;

    /**
     * Adds or updates one contact with the named tags; throws NewsletterFailed when the service refuses it or cannot be reached.
     * @param list<string> $tags Tag names; the service creates missing ones.
     */
    public function subscribe(string $email, string $note, array $tags = []): void;
}
