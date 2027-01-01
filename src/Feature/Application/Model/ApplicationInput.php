<?php

declare(strict_types=1);

namespace Vizyon\Feature\Application\Model;

use Vizyon\Feature\Funnel\Model\ContactOrigin;
use Vizyon\Feature\Mail\Model\MailMessage;
use Vizyon\Shared\Http\ApiException;

/** Validates a visitor's application against the questions of the funnel and rates it with their rules. */
final class ApplicationInput
{
    /** Returns name, email, phone, answers, fit, requestId, origin and bot; 422 with one message per field. */
    public static function read(mixed $input, array $questions): array
    {
        if (!is_array($input)) throw new ApiException(422, 'invalid_application', 'Die Angaben konnten nicht gelesen werden.');
        $errors = [];
        $text = static fn (string $key): string => is_string($input[$key] ?? null) && mb_check_encoding($input[$key], 'UTF-8') ? trim($input[$key]) : '';
        $values = ['name' => $text('name'), 'email' => strtolower($text('email')), 'phone' => $text('phone'), 'requestId' => $input['requestId'] ?? null,
            'bot' => ($input['website'] ?? '') !== '', 'origin' => ContactOrigin::read($input['origin'] ?? null)];
        if (mb_strlen($values['name']) < 2 || mb_strlen($values['name']) > 100 || preg_match('/[\x00-\x1F\x7F]/', $values['name'])) $errors['name'] = 'Bitte deinen Namen eingeben (2 bis 100 Zeichen).';
        if (!MailMessage::isAddress($values['email'])) $errors['email'] = 'Bitte eine gültige E-Mail-Adresse eingeben.';
        if (mb_strlen($values['phone']) > 40 || preg_match('/\A[0-9 +()\/.-]*\z/', $values['phone']) !== 1) $errors['phone'] = 'Bitte nur Ziffern, Leerzeichen und + ( ) / . - verwenden.';
        if (($input['consent'] ?? null) !== true) $errors['consent'] = 'Bitte den Hinweis zur Datenverarbeitung bestätigen.';
        if ($values['requestId'] !== null && (!is_string($values['requestId']) || !preg_match('/\A[a-f0-9]{32}\z/', $values['requestId']))) $errors['requestId'] = 'Bitte die Seite neu laden.';
        $given = is_array($input['answers'] ?? null) ? $input['answers'] : [];
        $answers = []; $fit = true;
        foreach ($questions as $question) {
            $answer = self::answer($question, $given[$question['id']] ?? null, $errors);
            if ($answer['fit'] === false) $fit = false;
            $answers[] = $answer;
        }
        if ($errors !== []) throw new ApiException(422, 'invalid_application', 'Bitte die markierten Felder prüfen.', $errors);
        return [...$values, 'answers' => $answers, 'fit' => $fit];
    }

    /** One stored answer with the question's wording; `fit` is null for a question without a rule. */
    private static function answer(array $question, mixed $raw, array &$errors): array
    {
        $value = is_string($raw) || is_int($raw) || is_float($raw) ? trim((string) $raw) : '';
        $key = "answers.{$question['id']}"; $fit = null;
        if ($value === '') {
            if ($question['required']) $errors[$key] = 'Bitte beantworten.';
        } elseif (!mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > 2000) {
            $errors[$key] = 'Höchstens 2000 Zeichen.'; $value = '';
        } elseif ($question['kind'] === 'choice' && !in_array($value, $question['options'], true)) {
            $errors[$key] = 'Bitte eine der Antworten wählen.';
        } elseif ($question['kind'] === 'number' && !is_numeric(str_replace(',', '.', $value))) {
            $errors[$key] = 'Bitte eine Zahl eingeben.';
        }
        if ($question['kind'] === 'choice' && $question['fit'] !== []) $fit = in_array($value, $question['fit'], true);
        if ($question['kind'] === 'number' && ($question['min'] !== null || $question['max'] !== null)) $fit = self::inRange($question, $value);
        return ['id' => $question['id'], 'label' => $question['label'], 'value' => $value, 'fit' => $fit];
    }

    private static function inRange(array $question, string $value): bool
    {
        $number = str_replace(',', '.', $value);
        return is_numeric($number) && ($question['min'] === null || $number >= $question['min']) && ($question['max'] === null || $number <= $question['max']);
    }
}
