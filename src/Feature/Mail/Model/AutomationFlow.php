<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Model;

/** What an automation of the newsletter service does, in Vizyon's terms: what starts it and which e-mails it sends in which order. */
final readonly class AutomationFlow
{
    public const SEGMENT = 'segment';
    public const NEW_CONTACT = 'new_contact';
    public const OTHER = 'other';

    /**
     * @param list<array{id: string, wait: ?int}> $mails In sending order; `wait` is the pause in minutes since the
     * e-mail before (or the start), 0 for at once, null when the service names a pause Vizyon cannot read.
     */
    public function __construct(public string $trigger = self::OTHER, public array $mails = []) {}

    /** @return array{trigger: string, emails: list<array{id: string, wait: ?int}>} The fields kept beside the automation's numbers. */
    public function numbers(): array
    {
        return ['trigger' => $this->trigger, 'emails' => $this->mails];
    }
}
