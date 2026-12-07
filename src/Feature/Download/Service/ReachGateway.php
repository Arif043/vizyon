<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Service;

/** Adds newsletter contacts to the external newsletter service (Hostinger Reach). */
interface ReachGateway
{
    /** True when an API token is set; otherwise nothing is transferred. */
    public function configured(): bool;

    /** Adds or updates one contact; throws ReachFailed when the service refuses it or cannot be reached. */
    public function subscribe(string $email, string $note): void;
}
