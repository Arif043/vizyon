<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Model;

use InvalidArgumentException;

/** In-memory attachment such as a calendar file; never a path on disk. */
final readonly class MailAttachment
{
    private const TYPES = ['text/calendar', 'text/plain'];

    /** Restricts names and types so queued data cannot reference files or inject headers. */
    public function __construct(public string $name, public string $type, public string $content)
    {
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,99}\z/', $name) || !in_array($type, self::TYPES, true)
            || $content === '' || strlen($content) > 262144) throw new InvalidArgumentException('Invalid e-mail attachment.');
    }

    /** Serializes for the outbox JSON column. */
    public function toArray(): array
    {
        return ['name' => $this->name, 'type' => $this->type, 'content' => base64_encode($this->content)];
    }

    /** Restores a stored attachment and validates it again. */
    public static function fromArray(array $data): self
    {
        $content = base64_decode((string) ($data['content'] ?? ''), true);
        if ($content === false) throw new InvalidArgumentException('Invalid stored e-mail attachment.');
        return new self((string) ($data['name'] ?? ''), (string) ($data['type'] ?? ''), $content);
    }
}
