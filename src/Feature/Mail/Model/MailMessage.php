<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Model;

use InvalidArgumentException;

/** One validated outgoing e-mail; rejects header injection and unbounded content before queueing. */
final readonly class MailMessage
{
    /** @param list<MailAttachment> $attachments */
    public function __construct(
        public string $purpose,
        public string $recipient,
        public string $recipientName,
        public string $subject,
        public string $text,
        public ?string $html = null,
        public array $attachments = [],
    ) {
        self::check(preg_match('/\A[a-z][a-z0-9_.-]{0,59}\z/', $purpose) === 1, 'purpose');
        self::check(self::isAddress($recipient), 'recipient');
        self::check(self::isLine($recipientName, 200) && self::isLine($subject, 255) && trim($subject) !== '', 'header');
        self::check($text !== '' && strlen($text) <= 100000 && ($html === null || strlen($html) <= 200000), 'body');
        self::check(count($attachments) <= 5, 'attachments');
    }

    /** Accepts one plain address without display name, comments or line breaks. */
    public static function isAddress(string $address): bool
    {
        return strlen($address) <= 254 && self::isLine($address, 254)
            && filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
    }

    private static function isLine(string $value, int $maximum): bool
    {
        return mb_check_encoding($value, 'UTF-8') && mb_strlen($value) <= $maximum && !preg_match('/[\x00-\x1F\x7F]/', $value);
    }

    private static function check(bool $condition, string $field): void
    {
        if (!$condition) throw new InvalidArgumentException('Invalid e-mail ' . $field . '.');
    }
}
