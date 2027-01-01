<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Model;

use Vizyon\Feature\Funnel\Model\FunnelTarget;

/**
 * Validates the optional next step of a download offer: the one offer visitors see right after the download
 * (thank-you page), for example a first appointment. All texts are plain text; the target is a path of the
 * website, an https address or another funnel (FunnelTarget).
 */
final class NextStepInput
{
    private const LIMITS = ['heading' => [120, false], 'text' => [600, true], 'label' => [60, false]];
    /** Longest target address. */
    public const URL_LENGTH = 500;

    /** Returns the clean step or notes errors under "nextStep.<field>". */
    public static function read(mixed $input, array &$errors): array
    {
        if (!is_array($input) || !is_bool($input['enabled'] ?? null)) { $errors['nextStep.enabled'] = 'Bitte Ja oder Nein wählen.'; return self::empty(); }
        $step = ['enabled' => $input['enabled']];
        foreach (self::LIMITS as $field => [$maximum, $multiline]) $step[$field] = self::text($input[$field] ?? '', $multiline, $maximum, $field, $errors);
        $step['url'] = self::url($input['url'] ?? '', $step['enabled'], $errors);
        if ($step['enabled']) {
            foreach (['heading', 'label'] as $field) if ($step[$field] === '' && !isset($errors["nextStep.$field"])) $errors["nextStep.$field"] = 'Bitte ausfüllen.';
        }
        return $step;
    }

    /** The step of an offer that has none yet. */
    public static function empty(): array
    {
        return ['enabled' => false, 'heading' => '', 'text' => '', 'label' => '', 'url' => ''];
    }

    /** What visitors get: the texts and the target of a switched-on step, or null. */
    public static function visible(?array $step): ?array
    {
        if ($step === null || !($step['enabled'] ?? false)) return null;
        return ['heading' => $step['heading'], 'text' => $step['text'], 'label' => $step['label'], 'url' => $step['url']];
    }

    /** A path of this website ("/termin") or an https address; never a script or a protocol-relative address. */
    private static function url(mixed $value, bool $enabled, array &$errors): string
    {
        $url = is_string($value) ? trim($value) : '';
        if ($url === '' && !$enabled) return '';
        if (FunnelTarget::offerId($url) !== '') return $url;
        $path = preg_match('~\A/(?!/)[^\s\x00-\x1F\x7F\\\\]*\z~', $url) === 1;
        $absolute = preg_match('~\Ahttps://[^\s\x00-\x1F\x7F\\\\]+\z~i', $url) === 1 && filter_var($url, FILTER_VALIDATE_URL) !== false;
        if (strlen($url) > self::URL_LENGTH || (!$path && !$absolute)) {
            $errors['nextStep.url'] = 'Bitte einen Pfad der Website wie /termin oder eine Adresse mit https:// eingeben.';
            return '';
        }
        return $url;
    }

    private static function text(mixed $value, bool $multiline, int $maximum, string $field, array &$errors): string
    {
        $pattern = $multiline ? '/[\x00-\x09\x0B-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/';
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || preg_match($pattern, str_replace("\r\n", "\n", $value))) {
            $errors["nextStep.$field"] = 'Bitte nur Text ohne Steuerzeichen eingeben.';
            return '';
        }
        $value = trim(str_replace("\r\n", "\n", $value));
        if (mb_strlen($value) > $maximum) $errors["nextStep.$field"] = "Höchstens {$maximum} Zeichen.";
        return $value;
    }
}
