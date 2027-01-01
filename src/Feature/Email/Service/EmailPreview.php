<?php

declare(strict_types=1);

namespace Vizyon\Feature\Email\Service;

/** Renders an e-mail as a contact would get it; implemented and registered by the feature that sends them. */
interface EmailPreview
{
    /** @return array{subject: string, text: string, html: string} */
    public function preview(array $email, string $title): array;
}
