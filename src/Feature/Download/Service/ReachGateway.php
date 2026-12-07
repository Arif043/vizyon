<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Service;

/** Adds newsletter contacts to the external newsletter service (Hostinger Reach). */
interface ReachGateway
{
    /** True when an API token is set; otherwise nothing is transferred. */
    public function configured(): bool;

    /** True when tags per download can be set; Reach needs a profile for that. */
    public function tagsAvailable(): bool;

    /**
     * Adds or updates one contact with the global tags and the named ones; throws ReachFailed when the service refuses it or cannot be reached.
     * @param list<string> $tags Tag names; missing tags are created in Reach.
     */
    public function subscribe(string $email, string $note, array $tags = []): void;
}
