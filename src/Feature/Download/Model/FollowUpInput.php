<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Model;

/** Validates who sends the follow-up e-mails of an offer and which tags its contacts get in the newsletter service. */
final class FollowUpInput
{
    public const VIZYON = 'vizyon';
    public const NEWSLETTER = 'newsletter';

    /**
     * Returns `sender` and `tags` (null: not sent, the stored ones stay), or null when the client does not send the
     * setting at all. Problems are noted under "followUp.sender" and "followUp.tags".
     * @return array{sender: string, tags: ?list<string>}|null
     */
    public static function read(mixed $input, array &$errors): ?array
    {
        if ($input === null) return null;
        $sender = is_array($input) ? ($input['sender'] ?? null) : null;
        if ($sender !== self::VIZYON && $sender !== self::NEWSLETTER) $errors['followUp.sender'] = 'Bitte wählen, wer die Follow-ups verschickt.';
        $tags = is_array($input) && array_key_exists('tags', $input) ? OfferInput::tags($input['tags'], $errors, 'followUp.tags') : null;
        return ['sender' => $sender === self::NEWSLETTER ? self::NEWSLETTER : self::VIZYON, 'tags' => $tags];
    }
}
