<?php

declare(strict_types=1);

namespace Vizyon\Feature\Application\Model;

use Vizyon\Feature\Funnel\Model\FunnelGraphInput;

/**
 * The application step of a funnel: questions with their rules, what unfit applicants get, the preparation text and
 * the appointment type of the conversation. Errors are noted under "apply.*" and "prepare.*".
 */
final class ApplicationSettings
{
    public const QUESTIONS = 12;

    /** Settings of a new application funnel. */
    public static function defaults(): array
    {
        return ['questions' => [
            ['id' => 'aaaa0001', 'label' => 'Worum geht es bei deinem Vorhaben?', 'kind' => 'text', 'required' => true, 'options' => [], 'fit' => [], 'min' => null, 'max' => null]],
            'unfitBooks' => false, 'rejectHeading' => 'Danke für deine Bewerbung', 'rejectText' => 'Im Moment passen wir nicht gut zusammen. Wir melden uns, falls sich das ändert.',
            'prepareHeading' => 'Vor unserem Gespräch', 'prepareText' => "Schreib dir auf:\n- dein wichtigstes Ziel\n- was du schon versucht hast\n- bis wann es stehen soll", 'service' => 0];
    }

    /** Validates what the dashboard sends and returns the stored form. */
    public static function read(mixed $input, array &$errors): array
    {
        $input = is_array($input) ? $input : [];
        $settings = ['questions' => self::questions($input['questions'] ?? null, $errors), 'unfitBooks' => ($input['unfitBooks'] ?? false) === true,
            'service' => max(0, (int) (is_numeric($input['service'] ?? 0) ? $input['service'] ?? 0 : 0))];
        foreach (['rejectHeading' => ['apply', 120], 'rejectText' => ['apply', 1000], 'prepareHeading' => ['prepare', 120], 'prepareText' => ['prepare', 3000]] as $key => [$step, $most]) {
            $text = trim(str_replace("\r\n", "\n", is_string($input[$key] ?? null) ? $input[$key] : ''));
            if (mb_strlen($text) > $most) $errors["$step.$key"] = "Höchstens {$most} Zeichen.";
            if ($text === '' && str_ends_with($key, 'Heading')) $errors["$step.$key"] = 'Bitte ausfüllen.';
            $settings[$key] = $text;
        }
        return $settings;
    }

    private static function questions(mixed $input, array &$errors): array
    {
        if (!is_array($input) || !array_is_list($input) || $input === [] || count($input) > self::QUESTIONS) {
            $errors['apply.questions'] = 'Eine Bewerbung hat 1 bis ' . self::QUESTIONS . ' Fragen.';
            return [];
        }
        $questions = []; $ids = [];
        foreach ($input as $index => $raw) {
            $question = self::question(is_array($raw) ? $raw : [], "apply.questions.$index", $errors);
            if (isset($ids[$question['id']])) $question['id'] = bin2hex(random_bytes(4));
            $ids[$question['id']] = true; $questions[] = $question;
        }
        return $questions;
    }

    private static function question(array $raw, string $key, array &$errors): array
    {
        $kind = in_array($raw['kind'] ?? '', ['text', 'choice', 'number'], true) ? $raw['kind'] : 'text';
        $label = FunnelGraphInput::line($raw['label'] ?? '', 200);
        if ($label === '') $errors["$key.label"] = 'Bitte die Frage eintragen.';
        $options = $kind === 'choice' ? self::lines($raw['options'] ?? []) : [];
        if ($kind === 'choice' && count($options) < 2) $errors["$key.options"] = 'Bitte mindestens zwei Antworten eintragen.';
        $min = $kind === 'number' ? self::number($raw['min'] ?? null, "$key.min", $errors) : null;
        $max = $kind === 'number' ? self::number($raw['max'] ?? null, "$key.max", $errors) : null;
        if ($min !== null && $max !== null && $min > $max) $errors["$key.max"] = 'Der Höchstwert liegt unter dem Mindestwert.';
        $id = preg_match('/\A[a-f0-9]{8}\z/', (string) ($raw['id'] ?? '')) ? $raw['id'] : bin2hex(random_bytes(4));
        return ['id' => $id, 'label' => $label, 'kind' => $kind, 'required' => ($raw['required'] ?? true) !== false, 'options' => $options,
            'fit' => array_values(array_intersect($options, self::lines($raw['fit'] ?? []))), 'min' => $min, 'max' => $max];
    }

    /** @return list<string> distinct, non-empty lines */
    private static function lines(mixed $value): array
    {
        $lines = [];
        foreach (is_array($value) ? $value : [] as $line) if (($line = FunnelGraphInput::line($line, 120)) !== '') $lines[$line] = $line;
        return array_slice(array_values($lines), 0, 12);
    }

    private static function number(mixed $value, string $key, array &$errors): ?float
    {
        if ($value === null || $value === '') return null;
        $number = is_string($value) ? str_replace(',', '.', trim($value)) : $value;
        if (!is_numeric($number) || abs((float) $number) > 1e12) { $errors[$key] = 'Bitte eine Zahl eingeben.'; return null; }
        return (float) $number;
    }
}
