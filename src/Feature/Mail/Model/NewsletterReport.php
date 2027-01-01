<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Model;

/** One automation, one of its e-mails or one tag as the newsletter service reports it, in Vizyon's terms. */
final readonly class NewsletterReport
{
    /** @param array<string, int|string|list<array{id: string, wait: ?int}>> $numbers @param string $sentAt As the service writes it, "" when unknown. */
    public function __construct(public string $id, public string $name, public array $numbers, public string $sentAt = '') {}
}
