<?php

declare(strict_types=1);

namespace Vizyon\Testing;

use Vizyon\Feature\Mail\Model\MailMessage;
use Vizyon\Feature\Mail\Service\{MailTransport, MailTransportFailed};

/** Records e-mails instead of opening network connections and fails on demand. */
final class FakeMailTransport implements MailTransport
{
    /** @var list<MailMessage> */
    public array $sent;
    public bool $configured = true;
    public int $failures = 0;
    private string $failureMessage = 'SMTP 421 try later';

    /** @param list<MailMessage> $sent Optional array of the caller that receives every delivered message. */
    public function __construct(array &$sent = [])
    {
        $this->sent = &$sent;
    }

    /** Mirrors an installation with or without SMTP, see `$configured`. */
    public function configured(): bool
    {
        return $this->configured;
    }

    /** Records the message, or throws while failures are pending. */
    public function send(MailMessage $message): void
    {
        if ($this->failures > 0) {
            $this->failures--;
            throw new MailTransportFailed($this->failureMessage);
        }
        $this->sent[] = $message;
    }

    /** Lets the next deliveries fail with MailTransportFailed. */
    public function failNext(int $times = 1, string $message = 'SMTP 421 try later'): void
    {
        $this->failures = $times;
        $this->failureMessage = $message;
    }

    /** Returns the most recently delivered message. */
    public function last(): ?MailMessage
    {
        return $this->sent === [] ? null : $this->sent[array_key_last($this->sent)];
    }

    /** @return list<MailMessage> Messages to one address, ignoring case. */
    public function to(string $address): array
    {
        $matches = static fn (MailMessage $message): bool => strcasecmp($message->recipient, $address) === 0;
        return array_values(array_filter($this->sent, $matches));
    }

    /** Number of delivered messages. */
    public function count(): int
    {
        return count($this->sent);
    }

    /** Forgets delivered messages and pending failures. */
    public function clear(): void
    {
        $this->sent = [];
        $this->failures = 0;
    }
}
