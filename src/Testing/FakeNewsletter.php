<?php

declare(strict_types=1);

namespace Vizyon\Testing;

use Vizyon\Feature\Mail\Service\{NewsletterFailed, NewsletterGateway};

/** Stands in for the newsletter service: keeps the contacts and refuses or fails on demand. */
final class FakeNewsletter implements NewsletterGateway
{
    /** @var list<array{0: string, 1: string, 2?: list<string>}> E-mail, note and, if any, tags. */
    public array $added = [];
    /** @var list<string> Addresses Reach rejects individually. */
    public array $refused = [];
    public ?NewsletterFailed $failure = null;

    /** Starts with a configured account including tags; switch both off for an installation without Reach. */
    public function __construct(public bool $configured = true, public bool $tagsAvailable = true) {}

    /** The name the dashboard shows. */
    public function name(): string { return 'Hostinger Reach'; }

    /** See `$configured`. */
    public function configured(): bool
    {
        return $this->configured;
    }

    /** See `$tagsAvailable`. */
    public function tagsAvailable(): bool
    {
        return $this->tagsAvailable;
    }

    /** Records the contact unless the service fails or refuses this address. */
    public function subscribe(string $email, string $note, array $tags = []): void
    {
        if ($this->failure !== null) throw $this->failure;
        if (in_array($email, $this->refused, true)) throw new NewsletterFailed('Reach lehnt die Adresse ab: invalid', true);
        $this->added[] = $tags === [] ? [$email, $note] : [$email, $note, $tags];
    }

    /** Rejects these addresses while all others are still accepted. */
    public function refuse(string ...$emails): void
    {
        $this->refused = array_values($emails);
    }

    /** Makes the whole service unavailable until recover() is called. */
    public function fail(string $message = 'Hostinger Reach ist nicht erreichbar.'): void
    {
        $this->failure = new NewsletterFailed($message);
    }

    /** Ends a general failure and accepts every address again. */
    public function recover(): void
    {
        $this->failure = null;
        $this->refused = [];
    }

    /** @return list<string> Addresses of all recorded contacts. */
    public function emails(): array
    {
        return array_column($this->added, 0);
    }

    /** @return array{0: string, 1: string, 2?: list<string>}|null */
    public function last(): ?array
    {
        return $this->added === [] ? null : $this->added[array_key_last($this->added)];
    }

    /** Number of recorded contacts. */
    public function count(): int
    {
        return count($this->added);
    }

    /** Forgets recorded contacts and failures. */
    public function clear(): void
    {
        $this->added = [];
        $this->recover();
    }
}
