<?php

declare(strict_types=1);

namespace Vizyon\Feature\General\Model;

use Vizyon\Shared\Http\ApiException;

/**
 * Editable subjects and texts of the e-mails Vizyon sends, in German and English; other website languages use English.
 * Stored values are overrides only: an empty field, or one equal to the default, keeps following the default.
 * Facts (date, place, contact details), links and the calendar file are added by the mail itself and are not editable.
 */
final class MailTexts
{
    public const LANGUAGES = ['de' => 'Deutsch', 'en' => 'Englisch'];

    /** Mail => label, who receives it, and its fields with the placeholders they may use; `required` must appear. */
    private const MAILS = [
        'appointment.confirmation' => ['label' => 'Terminbestätigung', 'hint' => 'An Besucher direkt nach der Buchung, mit Kalenderdatei.',
            'fields' => ['subject' => ['{service}', '{date}', '{name}'], 'body' => ['{name}', '{service}', '{date}']]],
        'appointment.reminder' => ['label' => 'Erinnerung', 'hint' => 'An Besucher vor dem Termin, wenn unter „Termine“ eine Erinnerung eingestellt ist.',
            'fields' => ['subject' => ['{service}', '{date}', '{name}'], 'body' => ['{name}', '{service}', '{date}']]],
        'appointment.customer_cancelled' => ['label' => 'Absage durch Besucher', 'hint' => 'An Besucher, nachdem sie selbst abgesagt haben.',
            'fields' => ['subject' => ['{service}', '{date}', '{name}'], 'body' => ['{name}', '{service}', '{date}']]],
        'appointment.operator_cancelled' => ['label' => 'Absage durch euch', 'hint' => 'An Besucher, wenn ihr im Dashboard absagt. Eine Begründung folgt automatisch unter dem Text.',
            'fields' => ['subject' => ['{service}', '{date}', '{name}'], 'body' => ['{name}', '{service}', '{date}']]],
        'appointment.cancel' => ['label' => 'Absagehinweis', 'hint' => 'Steht in Bestätigung und Erinnerung unter den Termindaten. Ohne Absagelink, etwa nach der Absagefrist, erscheint der zweite Text.',
            'fields' => ['link' => ['{deadline}', '{url}'], 'contact' => []], 'required' => ['link' => ['{url}']]],
        'appointment.notify_booked' => ['label' => 'Benachrichtigung: neue Buchung', 'hint' => 'An die Benachrichtigungsadresse unter „Termine“, mit allen Angaben der Buchung.',
            'fields' => ['subject' => ['{service}', '{date}', '{name}'], 'body' => ['{name}', '{service}', '{date}']]],
        'appointment.notify_cancelled' => ['label' => 'Benachrichtigung: Absage', 'hint' => 'An die Benachrichtigungsadresse, wenn Besucher absagen.',
            'fields' => ['subject' => ['{service}', '{date}', '{name}'], 'body' => ['{name}', '{service}', '{date}']]],
        'download.confirm' => ['label' => 'Download-Bestätigung', 'hint' => 'An Besucher, die eine Datei anfordern. Der Bestätigungslink folgt automatisch auf den Text.',
            'fields' => ['subject' => ['{title}'], 'body' => ['{title}'], 'newsletter' => [], 'closing' => ['{until}']]],
        'newsletter.confirm' => ['label' => 'Newsletter-Bestätigung', 'hint' => 'An Besucher, die sich ohne Datei zum Newsletter anmelden. Der Bestätigungslink folgt automatisch auf den Text.',
            'fields' => ['subject' => ['{title}'], 'body' => ['{title}'], 'closing' => ['{until}']]],
        'application.confirm' => ['label' => 'Bewerbungs-Funnel: Bestätigung', 'hint' => 'An Besucher, die sich auf der Seite mit der Fallstudie eintragen. Der Bestätigungslink folgt automatisch auf den Text.',
            'fields' => ['subject' => ['{title}'], 'body' => ['{title}'], 'closing' => ['{until}']]],
        'application.notify' => ['label' => 'Benachrichtigung: neue Bewerbung', 'hint' => 'An die Benachrichtigungsadresse unter „Termine“. Kontaktdaten und Antworten folgen automatisch unter dem Text.',
            'fields' => ['subject' => ['{title}', '{name}'], 'body' => ['{title}', '{name}']]],
        'sale.confirm' => ['label' => 'Verkaufs-Funnel: Bestellbestätigung', 'hint' => 'An Käufer nach bestätigter Zahlung. Positionen, Summe, Zugangslink und die Links zu AGB, Widerruf und Datenschutz folgen automatisch. Diese E-Mail braucht keine Newsletter-Einwilligung und ist keine Rechnung.',
            'fields' => ['subject' => ['{title}', '{name}'], 'body' => ['{title}', '{name}'], 'closing' => []]],
        'sale.notify' => ['label' => 'Benachrichtigung: neue Bestellung', 'hint' => 'An die Benachrichtigungsadresse unter „Termine“, mit den Positionen.',
            'fields' => ['subject' => ['{title}', '{name}'], 'body' => ['{title}', '{name}']]],
        'download.followup' => ['label' => 'Follow-up-Reihe: Fußzeile', 'hint' => 'Steht unter jeder E-Mail einer Follow-up-Reihe (Downloads). Der Abmeldelink folgt automatisch. Ergänze hier Anschrift und Impressum.',
            'fields' => ['footer' => ['{title}']]],
    ];

    private const FIELDS = ['subject' => ['Betreff', 200, false], 'body' => ['Text', 2000, true], 'link' => ['Mit Absagelink', 500, false],
        'contact' => ['Ohne Absagelink', 500, false], 'newsletter' => ['Hinweis zum Newsletter (nur beim Newsletter-Tausch)', 1000, true],
        'closing' => ['Schluss', 1000, true], 'footer' => ['Fußzeile', 1000, true]];

    private const PLACEHOLDERS = ['{name}' => 'Name des Besuchers', '{service}' => 'Terminart', '{date}' => 'Datum des Termins',
        '{deadline}' => 'Absagefrist', '{url}' => 'Absagelink', '{title}' => 'Titel der Datei oder Anmeldung', '{until}' => 'Ablauf des Links'];

    private const DEFAULTS = [
        'de' => [
            'application.confirm' => ['subject' => 'Bitte bestätige deine E-Mail-Adresse: {title}', 'body' => "Hallo,\n\nbitte bestätige deine E-Mail-Adresse über diesen Link. Danach kannst du dich bewerben:", 'closing' => "Der Link gilt bis {until}. Wenn du das nicht warst, ignoriere diese E-Mail."],
            'sale.confirm' => ['subject' => 'Deine Bestellung: {title}', 'body' => "Hallo {name},\n\nvielen Dank für deine Bestellung. Wir haben deine Zahlung erhalten:", 'closing' => 'Bei Fragen antworte einfach auf diese E-Mail.'],
            'sale.notify' => ['subject' => 'Neue Bestellung: {title}', 'body' => '{name} hat bestellt.'],
            'application.notify' => ['subject' => 'Neue Bewerbung: {name}', 'body' => 'Es gibt eine neue Bewerbung für „{title}“.'],
            'appointment.confirmation' => ['subject' => 'Terminbestätigung: {service} am {date}', 'body' => "Hallo {name},\ndein Termin ist bestätigt."],
            'appointment.reminder' => ['subject' => 'Erinnerung: {service} am {date}', 'body' => "Hallo {name},\nwir erinnern dich an deinen Termin."],
            'appointment.customer_cancelled' => ['subject' => 'Termin abgesagt: {service} am {date}', 'body' => "Hallo {name},\ndein Termin wurde wie gewünscht abgesagt."],
            'appointment.operator_cancelled' => ['subject' => 'Termin abgesagt: {service} am {date}',
                'body' => "Hallo {name},\nleider müssen wir deinen Termin absagen. Bitte buche bei Bedarf einen neuen Termin."],
            'appointment.cancel' => ['link' => 'Absagen bis {deadline}: {url}', 'contact' => 'Für eine Absage antworte bitte auf diese E-Mail.'],
            'appointment.notify_booked' => ['subject' => 'Neue Buchung: {service} am {date}', 'body' => 'Es gibt eine neue Buchung.'],
            'appointment.notify_cancelled' => ['subject' => 'Abgesagt: {service} am {date}', 'body' => '{name} hat den Termin abgesagt. Der Slot ist wieder frei.'],
            'download.confirm' => ['subject' => 'Dein Download: {title}',
                'body' => "Hallo,\n\ndu hast „{title}“ angefordert. Bitte bestätige deine E-Mail-Adresse über diesen Link, dann kannst du die Datei herunterladen:",
                'newsletter' => 'Mit der Bestätigung meldest du dich auch für unseren Newsletter an. Abmelden kannst du dich jederzeit über den Link in jedem Newsletter.',
                'closing' => "Der Link funktioniert bis {until}.\n\nDu hast nichts angefordert? Dann ignoriere diese E-Mail einfach; ohne Bestätigung löschen wir deine Adresse nach Ablauf des Links."],
            'newsletter.confirm' => ['subject' => 'Bitte bestätige deine Anmeldung: {title}',
                'body' => "Hallo,\n\ndu hast dich für „{title}“ angemeldet. Bitte bestätige deine E-Mail-Adresse über diesen Link:",
                'closing' => "Der Link funktioniert bis {until}.\n\nDu hast dich nicht angemeldet? Dann ignoriere diese E-Mail einfach; ohne Bestätigung löschen wir deine Adresse nach Ablauf des Links."],
            'download.followup' => ['footer' => 'Du bekommst diese E-Mail, weil du „{title}“ angefordert und weiteren E-Mails zugestimmt hast. Mit diesem Link meldest du dich ab:'],
        ],
        'en' => [
            'application.confirm' => ['subject' => 'Please confirm your e-mail address: {title}', 'body' => "Hello,\n\nplease confirm your e-mail address with this link. Then you can apply:", 'closing' => "The link works until {until}. If this was not you, ignore this e-mail."],
            'sale.confirm' => ['subject' => 'Your order: {title}', 'body' => "Hello {name},\n\nthank you for your order. We have received your payment:", 'closing' => 'If you have questions, just reply to this e-mail.'],
            'sale.notify' => ['subject' => 'New order: {title}', 'body' => '{name} placed an order.'],
            'application.notify' => ['subject' => 'New application: {name}', 'body' => 'There is a new application for “{title}”.'],
            'appointment.confirmation' => ['subject' => 'Appointment confirmed: {service} on {date}', 'body' => "Hello {name},\nyour appointment is confirmed."],
            'appointment.reminder' => ['subject' => 'Reminder: {service} on {date}', 'body' => "Hello {name},\nthis is a reminder of your appointment."],
            'appointment.customer_cancelled' => ['subject' => 'Appointment cancelled: {service} on {date}', 'body' => "Hello {name},\nyour appointment has been cancelled as requested."],
            'appointment.operator_cancelled' => ['subject' => 'Appointment cancelled: {service} on {date}',
                'body' => "Hello {name},\nunfortunately we have to cancel your appointment. Please book a new one if needed."],
            'appointment.cancel' => ['link' => 'Cancel until {deadline}: {url}', 'contact' => 'To cancel, please reply to this e-mail.'],
            'appointment.notify_booked' => ['subject' => 'New booking: {service} on {date}', 'body' => 'There is a new booking.'],
            'appointment.notify_cancelled' => ['subject' => 'Cancelled: {service} on {date}', 'body' => '{name} cancelled the appointment. The slot is free again.'],
            'download.confirm' => ['subject' => 'Your download: {title}',
                'body' => "Hello,\n\nyou requested “{title}”. Please confirm your e-mail address with this link to download the file:",
                'newsletter' => 'Confirming also signs you up for our newsletter. You can unsubscribe at any time with the link in every newsletter.',
                'closing' => "The link works until {until}.\n\nDid not request anything? Simply ignore this e-mail; without confirmation we delete your address when the link expires."],
            'newsletter.confirm' => ['subject' => 'Please confirm your sign-up: {title}',
                'body' => "Hello,\n\nyou signed up for “{title}”. Please confirm your e-mail address with this link:",
                'closing' => "The link works until {until}.\n\nDid not sign up? Simply ignore this e-mail; without confirmation we delete your address when the link expires."],
            'download.followup' => ['footer' => 'You receive this e-mail because you requested “{title}” and agreed to further e-mails. Unsubscribe with this link:'],
        ],
    ];

    /** Returns the text language of a website locale: German for de-*, English for everything else. */
    public static function language(string $locale): string
    {
        return str_starts_with(strtolower($locale), 'de') ? 'de' : 'en';
    }

    /** @return array<string, array<string, string>> the defaults of one language */
    public static function defaults(string $language): array
    {
        return self::DEFAULTS[$language];
    }

    /** Merges stored overrides over the defaults; unknown stored keys are ignored. */
    public static function effective(string $language, ?array $stored): array
    {
        $texts = self::DEFAULTS[$language];
        foreach ($texts as $mail => $fields) foreach ($fields as $field => $default) {
            $value = $stored[$language][$mail][$field] ?? null;
            if (is_string($value) && $value !== '') $texts[$mail][$field] = $value;
        }
        return $texts;
    }

    /** Describes every mail and field for the editor. */
    public static function catalog(): array
    {
        $mails = [];
        foreach (self::MAILS as $key => $mail) {
            $fields = [];
            foreach ($mail['fields'] as $field => $placeholders) {
                [$label, $max, $multiline] = self::FIELDS[$field];
                $fields[] = ['name' => $field, 'label' => $label, 'maxLength' => $max, 'multiline' => $multiline,
                    'placeholders' => array_map(static fn (string $p): array => ['token' => $p, 'label' => self::PLACEHOLDERS[$p]], $placeholders),
                    'required' => $mail['required'][$field] ?? []];
            }
            $mails[] = ['key' => $key, 'label' => $mail['label'], 'hint' => $mail['hint'], 'fields' => $fields];
        }
        return $mails;
    }

    /**
     * Validates one language's texts and returns the overrides to store, without the fields equal to their default.
     * @return array<string, array<string, string>>
     */
    public static function validate(mixed $texts, string $language): array
    {
        if (!is_array($texts)) self::invalid([], 'Bitte die Texte mitsenden.');
        $errors = []; $overrides = [];
        foreach ($texts as $mail => $fields) {
            if (!is_string($mail) || !isset(self::MAILS[$mail]) || !is_array($fields)) self::invalid([], 'Unbekannte E-Mail: ' . (is_string($mail) ? $mail : '?') . '.');
            foreach ($fields as $field => $value) {
                if (!is_string($field) || !isset(self::MAILS[$mail]['fields'][$field])) self::invalid([], "Unbekanntes Feld $mail.$field.");
                $error = self::check($mail, $field, $value);
                if ($error !== null) { $errors["$mail.$field"] = $error; continue; }
                $value = trim(str_replace(["\r\n", "\r"], "\n", (string) $value));
                if ($value !== '' && $value !== self::DEFAULTS[$language][$mail][$field]) $overrides[$mail][$field] = $value;
            }
        }
        if ($errors !== []) self::invalid($errors, 'Bitte die markierten Texte prüfen.');
        return $overrides;
    }

    private static function check(string $mail, string $field, mixed $value): ?string
    {
        if ($value === null) return null;
        [, $max, $multiline] = self::FIELDS[$field];
        if (!is_string($value) || preg_match('//u', $value) !== 1 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) return 'Bitte gültigen Text ohne Steuerzeichen eingeben.';
        if (!$multiline && preg_match('/[\r\n]/', $value)) return 'Bitte ohne Zeilenumbruch eingeben.';
        if (mb_strlen($value) > $max) return "Bitte höchstens $max Zeichen eingeben.";
        $allowed = self::MAILS[$mail]['fields'][$field];
        preg_match_all('/\{[^{}\s]*\}/u', $value, $found);
        $unknown = array_values(array_diff(array_unique($found[0]), $allowed));
        if ($unknown !== []) return 'Unbekannter Platzhalter ' . implode(', ', $unknown) . ($allowed === [] ? '. Hier sind keine Platzhalter möglich.' : '. Möglich: ' . implode(', ', $allowed) . '.');
        foreach (self::MAILS[$mail]['required'][$field] ?? [] as $required) {
            if (trim($value) !== '' && !str_contains($value, $required)) return "Der Platzhalter $required muss enthalten sein.";
        }
        return null;
    }

    private static function invalid(array $fields, string $message): never
    {
        throw new ApiException(422, 'invalid_mail_texts', $message, $fields);
    }
}
