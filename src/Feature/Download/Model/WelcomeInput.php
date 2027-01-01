<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Model;

/**
 * Validates the optional offer visitors see right after they sent the form, while the confirmation e-mail is on its
 * way. All fields empty means no offer; otherwise heading, button label and target are needed. The target follows
 * the rules of the next step (a path of the website or an https address).
 */
final class WelcomeInput
{
    private const FIELDS = ['heading', 'text', 'label', 'url'];

    /** Returns the clean offer or notes errors under "welcome.<field>". */
    public static function read(mixed $input, array &$errors): array
    {
        if (!is_array($input)) { $errors['welcome.heading'] = 'Die Angaben konnten nicht gelesen werden.'; return self::empty(); }
        $values = array_intersect_key($input, array_flip(self::FIELDS));
        $filled = array_filter($values, static fn (mixed $value): bool => $value !== null && (!is_string($value) || trim($value) !== ''));
        $found = [];
        $step = NextStepInput::read(['enabled' => $filled !== [], ...$values], $found);
        foreach ($found as $key => $message) $errors['welcome' . substr($key, strlen('nextStep'))] = $message;
        return array_diff_key($step, ['enabled' => true]);
    }

    /** The offer of a funnel that has none. */
    public static function empty(): array
    {
        return ['heading' => '', 'text' => '', 'label' => '', 'url' => ''];
    }

    /** What visitors get, or null without an offer. */
    public static function visible(?array $welcome): ?array
    {
        return ($welcome['url'] ?? '') === '' ? null : [...self::empty(), ...$welcome];
    }
}
