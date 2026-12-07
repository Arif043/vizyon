<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use DateTimeImmutable;
use DateTimeZone;

/** Subjects and lines of booking e-mails in German and English; other languages fall back to English. */
final class BookingMailText
{
    private const TEXTS = [
        'de' => [
            'confirmation' => ['Terminbestätigung: {service} am {date}', ['Guten Tag {name},', 'Ihr Termin ist bestätigt.']],
            'reminder' => ['Erinnerung: {service} am {date}', ['Guten Tag {name},', 'wir erinnern Sie an Ihren Termin.']],
            'customer_cancelled' => ['Termin abgesagt: {service} am {date}', ['Guten Tag {name},', 'Ihr Termin wurde wie gewünscht abgesagt.']],
            'operator_cancelled' => ['Termin abgesagt: {service} am {date}', ['Guten Tag {name},', 'Leider müssen wir Ihren Termin absagen. Bitte buchen Sie bei Bedarf einen neuen Termin.']],
            'notify_booked' => ['Neue Buchung: {service} am {date}', ['Es gibt eine neue Buchung.']],
            'notify_cancelled' => ['Abgesagt: {service} am {date}', ['{name} hat den Termin abgesagt. Der Slot ist wieder frei.']],
            'labels' => ['service' => 'Termin', 'when' => 'Wann', 'location' => 'Ort', 'name' => 'Name', 'email' => 'E-Mail', 'phone' => 'Telefon', 'message' => 'Nachricht', 'reason' => 'Begründung'],
            'cancel' => 'Absagen bis {deadline}: {url}', 'contact' => 'Für eine Absage antworten Sie bitte auf diese E-Mail.',
            'weekdays' => ['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'], 'date' => '{weekday}, {d}.{m}.{y}', 'time' => '{time} Uhr',
        ],
        'en' => [
            'confirmation' => ['Appointment confirmed: {service} on {date}', ['Hello {name},', 'your appointment is confirmed.']],
            'reminder' => ['Reminder: {service} on {date}', ['Hello {name},', 'this is a reminder of your appointment.']],
            'customer_cancelled' => ['Appointment cancelled: {service} on {date}', ['Hello {name},', 'your appointment has been cancelled as requested.']],
            'operator_cancelled' => ['Appointment cancelled: {service} on {date}', ['Hello {name},', 'unfortunately we have to cancel your appointment. Please book a new one if needed.']],
            'notify_booked' => ['New booking: {service} on {date}', ['There is a new booking.']],
            'notify_cancelled' => ['Cancelled: {service} on {date}', ['{name} cancelled the appointment. The slot is free again.']],
            'labels' => ['service' => 'Appointment', 'when' => 'When', 'location' => 'Location', 'name' => 'Name', 'email' => 'E-mail', 'phone' => 'Phone', 'message' => 'Message', 'reason' => 'Reason'],
            'cancel' => 'Cancel until {deadline}: {url}', 'contact' => 'To cancel, please reply to this e-mail.',
            'weekdays' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'], 'date' => '{weekday}, {y}-{m}-{d}', 'time' => '{time}',
        ],
    ];
    private const NOTIFY = ['notify_booked', 'notify_cancelled'];
    private const WITH_CANCEL = ['confirmation', 'reminder'];

    /** Returns [subject, lines] for a kind; $booking comes from AppointmentBooking::details(), $cancel holds url and deadline or null. */
    public static function compose(string $kind, array $booking, DateTimeZone $zone, ?array $cancel = null): array
    {
        $texts = self::TEXTS[str_starts_with($booking['locale'], 'de') ? 'de' : 'en'];
        $values = ['{service}' => $booking['typeName'], '{name}' => $booking['name'], '{date}' => self::date($texts, $booking['startsAt'], $zone)];
        [$subject, $intro] = $texts[$kind];
        $lines = [...array_map(static fn (string $line): string => strtr($line, $values), $intro), ''];
        if ($kind === 'operator_cancelled' && ($booking['cancelReason'] ?? '') !== '') $lines = [...$lines, $texts['labels']['reason'] . ': ' . $booking['cancelReason'], ''];
        $lines = [...$lines, ...self::facts($texts, $booking, $zone, in_array($kind, self::NOTIFY, true))];
        if (in_array($kind, self::WITH_CANCEL, true)) $lines = [...$lines, '', $cancel === null ? $texts['contact']
            : strtr($texts['cancel'], ['{deadline}' => self::moment($texts, $cancel['deadline'], $zone), '{url}' => $cancel['url']])];
        return [strtr($subject, $values), $lines];
    }

    /** Returns the readable local period, for example "Montag, 07.12.2026, 09:00–09:30 Uhr". */
    public static function period(array $booking, DateTimeZone $zone): string
    {
        $texts = self::TEXTS[str_starts_with($booking['locale'], 'de') ? 'de' : 'en'];
        $end = Utc::of($booking['endsAt'])->setTimezone($zone)->format('H:i');
        return self::date($texts, $booking['startsAt'], $zone) . ', ' . strtr($texts['time'], ['{time}' => Utc::of($booking['startsAt'])->setTimezone($zone)->format('H:i') . '–' . $end]);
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
