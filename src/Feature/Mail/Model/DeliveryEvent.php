<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Model;

use InvalidArgumentException;

/** What a sending service reports about one recipient, in Vizyon's own terms; providers are translated into this. */
final readonly class DeliveryEvent
{
    /** The address does not exist or refuses e-mail for good. */
    public const BOUNCED = 'bounced';
    /** The recipient marked an e-mail as spam. */
    public const COMPLAINED = 'complained';
    /** The recipient unsubscribed at the sending service. */
    public const UNSUBSCRIBED = 'unsubscribed';
    public const KINDS = [self::BOUNCED, self::COMPLAINED, self::UNSUBSCRIBED];

    public string $email;
    public string $reason;

    /** Keeps the lower-case address, the kind and a short reason for the log. */
    public function __construct(string $email, public string $kind, string $reason = '')
    {
        if (!MailMessage::isAddress($email)) throw new InvalidArgumentException('A delivery event needs a valid e-mail address.');
        if (!in_array($kind, self::KINDS, true)) throw new InvalidArgumentException('Unknown kind of delivery event.');
        $this->email = mb_strtolower($email);
        $this->reason = mb_substr(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $reason) ?? '', 0, 200);
    }
}
