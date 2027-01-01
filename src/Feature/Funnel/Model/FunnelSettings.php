<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Model;

use Vizyon\Feature\Download\Model\{Hooks, LeadOrigin, NextStepInput, SeriesInput, WelcomeInput};

/**
 * Turns the settings of the steps into the validated parts of a download offer and names every problem by its
 * step: "optin.hooks.0.heading", "goal.url", "m1.subject", "s1a2b3c4d.target".
 */
final class FunnelSettings
{
    /** The hooks and their distribution from the opt-in step; what a client does not send stays as stored (null). */
    public static function hooks(array $settings, array &$errors): array
    {
        $random = $settings['hookRandom'] ?? null;
        if ($random !== null && !is_bool($random)) $errors['optin.hookRandom'] = 'Bitte Ja oder Nein wählen.';
        return ['hooks' => array_key_exists('hooks', $settings) ? Hooks::read($settings['hooks'], 'optin.hooks', $errors) : null,
            'hookRandom' => is_bool($random) ? $random : null];
    }

    /** The next step from the thank-you page and the goal; `linked` switches it on. */
    public static function nextStep(array $thanks, ?array $goal, bool $linked, array &$errors): array
    {
        $found = [];
        $step = NextStepInput::read(['enabled' => $linked, 'heading' => $thanks['heading'] ?? '', 'text' => $thanks['text'] ?? '', 'label' => $thanks['label'] ?? '', 'url' => $goal['url'] ?? ''], $found);
        foreach ($found as $key => $message) $errors[($key === 'nextStep.url' ? 'goal.' : 'thanks.') . substr($key, 9)] = $message;
        return $step;
    }

    /** The offer right after signing up; its errors are already keyed by the step ("welcome.url"). */
    public static function welcome(array $settings, array &$errors): array
    {
        return WelcomeInput::read($settings, $errors);
    }

    /** The series from the connected e-mails in their order; `$mails` maps step ids to settings. */
    public static function series(array $mails, bool $stopOnBooking, array &$errors): array
    {
        $found = []; $ids = array_keys($mails);
        $series = SeriesInput::read(['enabled' => $mails !== [], 'stopOnBooking' => $stopOnBooking, 'mails' => array_map(self::mail(...), array_values($mails))], $found);
        foreach ($found as $key => $message) {
            if (preg_match('/\Aseries\.mails\.(\d+)\.(\w+)\z/', $key, $match)) $errors["{$ids[(int) $match[1]]}.{$match[2]}"] = $message;
            else $errors['graph'] = $message;
        }
        return $series;
    }

    /** An e-mail as the series expects it; a day typed as text counts as a number. */
    public static function mail(array $settings): array
    {
        $day = $settings['day'] ?? 0;
        if (is_string($day) && preg_match('/\A\d{1,3}\z/', trim($day))) $day = (int) trim($day);
        return ['day' => $day === '' ? 0 : $day, 'subject' => $settings['subject'] ?? '', 'body' => $settings['body'] ?? ''];
    }

    /** An unconnected e-mail is kept as typed, only cleaned and cut, so unfinished drafts survive a save. */
    public static function draft(array $settings): array
    {
        $mail = self::mail($settings); $body = is_string($mail['body']) && mb_check_encoding($mail['body'], 'UTF-8') ? $mail['body'] : '';
        return ['day' => is_int($mail['day']) ? max(0, min(SeriesInput::LAST_DAY, $mail['day'])) : 0, 'subject' => FunnelGraphInput::line($mail['subject'], SeriesInput::SUBJECT),
            'body' => mb_substr(trim((string) preg_replace('/[\x00-\x09\x0B-\x1F\x7F]+/', ' ', str_replace("\r\n", "\n", $body))), 0, SeriesInput::BODY)];
    }

    /** A source that is counted on its own: a campaign link (utm_source) or a page of the website. */
    public static function source(array $node, array &$errors): array
    {
        $kind = ($node['settings']['kind'] ?? '') === 'link' ? 'link' : 'page'; $target = $node['settings']['target'] ?? '';
        $origin = LeadOrigin::read($kind === 'link' ? ['source' => $target] : ['entryPath' => is_string($target) ? rtrim(trim($target), '/') ?: '/' : '']);
        $clean = $kind === 'link' ? $origin['source'] : $origin['entryPath'];
        if (!is_string($target) || trim($target) === '') $errors["{$node['id']}.target"] = 'Bitte ausfüllen, sonst lässt sich diese Quelle nicht zählen.';
        elseif ($clean === '') $errors["{$node['id']}.target"] = $kind === 'link' ? 'Bitte den Wert von utm_source eingeben, zum Beispiel linkedin.' : 'Bitte einen Pfad der Website eingeben, zum Beispiel /blog/mein-beitrag.';
        return ['id' => $node['id'], 'kind' => $kind, 'title' => $node['title'] !== '' ? $node['title'] : $clean, 'target' => $clean];
    }
}
