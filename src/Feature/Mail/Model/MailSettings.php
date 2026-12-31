<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Model;

use InvalidArgumentException;

/** SMTP access and the sending limit, read from the environment only; the password never appears in output or the CMS. */
final readonly class MailSettings
{
    public const ENCRYPTIONS = ['starttls', 'smtps', 'none'];

    /** Validates the configured values once; an empty host means e-mail is not configured. */
    public function __construct(
        public string $host,
        public int $port,
        public string $username,
        #[\SensitiveParameter] public string $password,
        public string $encryption,
        public string $from,
        public string $fromName,
        public int $hourlyLimit = 0,
    ) {
        if (!in_array($encryption, self::ENCRYPTIONS, true)) throw new InvalidArgumentException('MAIL_SMTP_ENCRYPTION must be starttls, smtps or none.');
        if ($hourlyLimit < 0) throw new InvalidArgumentException('MAIL_HOURLY_LIMIT must not be negative.');
        if ($port < 1 || $port > 65535) throw new InvalidArgumentException('MAIL_SMTP_PORT must be between 1 and 65535.');
        if ($host !== '' && !MailMessage::isAddress($from)) throw new InvalidArgumentException('MAIL_FROM must be a valid e-mail address.');
        if (preg_match('/[\x00-\x1F\x7F]/', $host . $username . $fromName)) throw new InvalidArgumentException('Mail settings must not contain control characters.');
    }

    /** Reads the settings array built in config/settings.php. */
    public static function fromArray(array $mail): self
    {
        return new self((string) ($mail['host'] ?? ''), (int) ($mail['port'] ?? 587), (string) ($mail['username'] ?? ''),
            (string) ($mail['password'] ?? ''), (string) ($mail['encryption'] ?? 'starttls'),
            (string) ($mail['from'] ?? ''), (string) ($mail['from_name'] ?? ''), (int) ($mail['hourly_limit'] ?? 0));
    }

    /** Without a host no delivery is attempted and queued e-mails wait. */
    public function configured(): bool
    {
        return $this->host !== '';
    }
}
