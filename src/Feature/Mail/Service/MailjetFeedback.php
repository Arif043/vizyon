<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Service;

use InvalidArgumentException;
use Vizyon\Feature\Mail\Model\{DeliveryEvent, MailMessage};

/** Mailjet's event webhook: one JSON event or, with grouped events, a list of them. */
final class MailjetFeedback implements DeliveryFeedback
{
    /** Keeps permanent bounces, recipient blocks, spam complaints and unsubscribes; everything else needs no reaction. */
    public function events(string $body): array
    {
        $data = json_decode($body, true);
        if (!is_array($data)) throw new InvalidArgumentException('The body is not JSON.');
        $events = [];
        foreach (array_is_list($data) ? $data : [$data] as $item) {
            if (!is_array($item) || !is_string($item['event'] ?? null)) throw new InvalidArgumentException('An event has no type.');
            $kind = self::kind($item); $email = $item['email'] ?? null;
            if ($kind !== null && is_string($email) && MailMessage::isAddress($email)) $events[] = new DeliveryEvent($email, $kind, self::reason($item));
        }
        return $events;
    }

    private static function kind(array $item): ?string
    {
        return match ($item['event']) {
            'bounce' => ($item['hard_bounce'] ?? false) === true ? DeliveryEvent::BOUNCED : null,
            // Mailjet blocks for many reasons; only those about the recipient say the address is dead.
            'blocked' => ($item['error_related_to'] ?? '') === 'recipient' ? DeliveryEvent::BOUNCED : null,
            'spam' => DeliveryEvent::COMPLAINED,
            'unsub' => DeliveryEvent::UNSUBSCRIBED,
            default => null,
        };
    }

    private static function reason(array $item): string
    {
        $parts = array_filter([$item['error'] ?? null, $item['source'] ?? null], 'is_string');
        return 'Mailjet ' . $item['event'] . ($parts !== [] ? ': ' . implode(', ', $parts) : '');
    }
}
