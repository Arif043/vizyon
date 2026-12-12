<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Builds booking e-mails from the editable texts (see General\Model\MailTexts) and the fixed facts: date, place,
 * contact details and the cancel line. Labels and date formats are German or English; other languages use English.
 */
final class BookingMailText
{
    private const FORMATS = [
        'de' => [
            'labels' => ['service' => 'Termin', 'when' => 'Wann', 'location' => 'Ort', 'name' => 'Name', 'email' => 'E-Mail', 'phone' => 'Telefon', 'message' => 'Nachricht', 'reason' => 'Begründung'],
            'weekdays' => ['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'], 'date' => '{weekday}, {d}.{m}.{y}', 'time' => '{time} Uhr',
        ],
        'en' => [
            'labels' => ['service' => 'Appointment', 'when' => 'When', 'location' => 'Location', 'name' => 'Name', 'email' => 'E-mail', 'phone' => 'Phone', 'message' => 'Message', 'reason' => 'Reason'],
            'weekdays' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'], 'date' => '{weekday}, {y}-{m}-{d}', 'time' => '{time}',
        ],
    ];
    private const NOTIFY = ['notify_booked', 'notify_cancelled'];
    private const WITH_CANCEL = ['confirmation', 'reminder'];

    /**
     * Returns [subject, lines] for a kind; $booking comes from AppointmentBooking::details(), $cancel holds url and deadline or null,
     * $texts are the effective mail texts of the booking's language.
     */
    public static function compose(string $kind, array $booking, DateTimeZone $zone, ?array $cancel, array $texts): array
    {
        $format = self::format($booking);
        $values = ['{service}' => $booking['typeName'], '{name}' => $booking['name'], '{date}' => self::date($format, $booking['startsAt'], $zone)];
        $mail = $texts['appointment.' . $kind];
        $lines = [...explode("\n", strtr($mail['body'], $values)), ''];
        if ($kind === 'operator_cancelled' && ($booking['cancelReason'] ?? '') !== '') $lines = [...$lines, $format['labels']['reason'] . ': ' . $booking['cancelReason'], ''];
        $lines = [...$lines, ...self::facts($format, $booking, $zone, in_array($kind, self::NOTIFY, true))];
        if (in_array($kind, self::WITH_CANCEL, true)) $lines = [...$lines, '', $cancel === null ? $texts['appointment.cancel']['contact']
            : strtr($texts['appointment.cancel']['link'], ['{deadline}' => self::moment($format, $cancel['deadline'], $zone), '{url}' => $cancel['url']])];
        return [str_replace(["\r", "\n"], ' ', strtr($mail['subject'], $values)), $lines];
    }

    /** Returns the readable local period, for example "Montag, 07.12.2026, 09:00–09:30 Uhr". */
    public static function period(array $booking, DateTimeZone $zone): string
    {
        $texts = self::format($booking);
        $end = Utc::of($booking['endsAt'])->setTimezone($zone)->format('H:i');
        return self::date($texts, $booking['startsAt'], $zone) . ', ' . strtr($texts['time'], ['{time}' => Utc::of($booking['startsAt'])->setTimezone($zone)->format('H:i') . '–' . $end]);
    }

    private static function format(array $booking): array
    {
        return self::FORMATS[str_starts_with(strtolower($booking['locale']), 'de') ? 'de' : 'en'];
    }

    private static function facts(array $texts, array $booking, DateTimeZone $zone, bool $operator): array
    {
        $labels = $texts['labels'];
        $facts = [$labels['service'] => $booking['typeName'], $labels['when'] => self::period($booking, $zone), $labels['location'] => $booking['location']];
        if ($operator) $facts += [$labels['name'] => $booking['name'], $labels['email'] => $booking['email'], $labels['phone'] => $booking['phone'], $labels['message'] => $booking['message']];
        $lines = [];
        foreach ($facts as $label => $value) if ($value !== '') $lines[] = $label . ': ' . $value;
        return $lines;
    }

    private static function date(array $texts, DateTimeImmutable $instant, DateTimeZone $zone): string
    {
        $local = Utc::of($instant)->setTimezone($zone);
        return strtr($texts['date'], ['{weekday}' => $texts['weekdays'][(int) $local->format('N') - 1],
            '{d}' => $local->format('d'), '{m}' => $local->format('m'), '{y}' => $local->format('Y')]);
    }

    private static function moment(array $texts, DateTimeImmutable $instant, DateTimeZone $zone): string
    {
        return self::date($texts, $instant, $zone) . ', ' . strtr($texts['time'], ['{time}' => Utc::of($instant)->setTimezone($zone)->format('H:i')]);
    }
}
