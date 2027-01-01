<?php

declare(strict_types=1);

namespace Vizyon\Feature\Email\Service;

/** Where the e-mails are used; implemented and registered by the feature that refers to them. */
interface EmailUsage
{
    /** @return array<string, list<array{id: string, name: string, draft: bool}>> per e-mail id the places using it. */
    public function all(): array;
}
