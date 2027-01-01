<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Service;

use Vizyon\Feature\Mail\Model\AutomationFlow;

/** Reads the steps of a Reach automation, ordered by `step_order`: trigger, pauses and e-mails; other steps are skipped. */
final class HostingerReachFlow
{
    private const TRIGGERS = ['contact_entered_segment' => AutomationFlow::SEGMENT, 'new_contact' => AutomationFlow::NEW_CONTACT];
    private const MINUTES = ['minute' => 1, 'minutes' => 1, 'hour' => 60, 'hours' => 60, 'day' => 1440, 'days' => 1440, 'week' => 10080, 'weeks' => 10080];

    /** Reads the answer, a list which Reach wraps in `data`; throws NewsletterFailed on anything else. */
    public static function read(array $answer): AutomationFlow
    {
        $trigger = AutomationFlow::OTHER; $mails = []; $wait = 0;
        foreach (self::steps($answer) as $step) {
            $value = (string) ($step['value'] ?? '');
            if (($step['type'] ?? '') === 'trigger') $trigger = self::TRIGGERS[$value] ?? AutomationFlow::OTHER;
            if ($value === 'delay') $wait = self::add($wait, $step['config'] ?? null);
            if ($value === 'send_email' && ($id = self::campaign($step)) !== null) {
                $mails[$id] ??= ['id' => $id, 'wait' => $wait];
                $wait = 0;
            }
        }
        return new AutomationFlow($trigger, array_values($mails));
    }

    /** @return list<array> */
    private static function steps(array $answer): array
    {
        $steps = $answer['data'] ?? $answer;
        if (!is_array($steps) || !array_is_list($steps)) throw new NewsletterFailed('Hostinger Reach antwortet in einem unbekannten Format.');
        $steps = array_values(array_filter($steps, is_array(...)));
        usort($steps, static fn (array $a, array $b) => (int) ($a['step_order'] ?? 0) <=> (int) ($b['step_order'] ?? 0));
        return $steps;
    }

    /** Adds one pause; an unreadable one makes the whole wait unknown. */
    private static function add(?int $wait, mixed $config): ?int
    {
        $unit = is_array($config) ? (self::MINUTES[$config['unit'] ?? ''] ?? null) : null;
        $value = is_array($config) && is_numeric($config['value'] ?? null) ? (int) $config['value'] : null;
        return $wait === null || $unit === null || $value === null ? null : $wait + max(0, $value) * $unit;
    }

    private static function campaign(array $step): ?string
    {
        $id = is_array($step['config'] ?? null) ? ($step['config']['campaign_uuid'] ?? null) : null;
        return is_string($id) && preg_match('/\A[A-Za-z0-9-]{1,64}\z/', $id) ? $id : null;
    }
}
