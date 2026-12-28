<?php

declare(strict_types=1);

/** Editable e-mail texts: editor API, access, validation, overrides in the sent mails, defaults and the migration. */

use App\Migrations\Version20261216090000;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Psr\Log\NullLogger;
use Vizyon\Feature\Appointment\Model\BookingMailText;
use Vizyon\Feature\General\Service\MailTextService;

require __DIR__ . '/Feature/Download/setup.php';

$directory = sys_get_temp_dir() . '/vizyon-mail-texts-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
$sent = []; $app = downloadApp($directory, $sent);
$path = '/api/v1/admin/settings/mail-texts';
$field = static fn (array $response, string $name): bool => $response[0] === 422 && isset($response[1]['error']['fields'][$name]);

try {
    authCheck(authRequest($app, 'GET', $path)[0] === 401, 'The editor needs a login.');
    $csrf = downloadAdmin($app);
    [$status, $editor] = authRequest($app, 'GET', $path);
    $editor = $editor['data'];
    authCheck($status === 200 && array_column($editor['languages'], 'code') === ['de', 'en'] && $editor['languages'][0]['locales'] === ['de-DE'],
        'The editor offers German first (website default) and English for en-GB.');
    authCheck($editor['texts']['de'] === $editor['defaults']['de'] && $editor['texts']['de']['appointment.confirmation']['body'] === "Hallo {name},\ndein Termin ist bestätigt.",
        'Without edits the defaults apply; German addresses visitors informally.');
    authCheck(in_array('download.confirm', array_column($editor['mails'], 'key'), true) && in_array('download.followup', array_column($editor['mails'], 'key'), true) && count($editor['mails']) === 9, 'All nine mails are editable.');

    $formal = ['appointment.confirmation' => ['subject' => 'Ihr Termin: {service} am {date}', 'body' => "Guten Tag {name},\nIhr Termin ist bestätigt."],
        'appointment.cancel' => ['link' => 'Absage bis {deadline} unter {url}', 'contact' => 'Für eine Absage antworten Sie bitte auf diese E-Mail.'],
        'download.confirm' => ['subject' => 'Ihr Download: {title}', 'body' => "Guten Tag,\n\nSie haben „{title}“ angefordert. Bitte bestätigen Sie:",
            'newsletter' => '', 'closing' => "Gültig bis {until}.\n\nNicht angefordert? Dann ignorieren Sie diese E-Mail."]];
    authCheck(authRequest($app, 'POST', $path, ['language' => 'de', 'texts' => $formal])[0] === 403, 'Saving needs CSRF.');
    authCheck($field(authRequest($app, 'POST', $path, ['language' => 'de', 'texts' => ['download.confirm' => ['body' => 'Hallo {vorname}']]], $csrf), 'download.confirm.body'),
        'Unknown placeholders are rejected at their field.');
    authCheck($field(authRequest($app, 'POST', $path, ['language' => 'de', 'texts' => ['appointment.cancel' => ['link' => 'Absagen bis {deadline}']]], $csrf), 'appointment.cancel.link'),
        'The cancel line must keep the link.');
    authCheck($field(authRequest($app, 'POST', $path, ['language' => 'de', 'texts' => ['appointment.reminder' => ['subject' => "Zeile\nzwei"]]], $csrf), 'appointment.reminder.subject'),
        'Subjects stay on one line.');
    authCheck($field(authRequest($app, 'POST', $path, ['language' => 'de', 'texts' => ['appointment.reminder' => ['body' => str_repeat('x', 2001)]]], $csrf), 'appointment.reminder.body'),
        'Texts have a length limit.');
    authCheck(authRequest($app, 'POST', $path, ['language' => 'fr', 'texts' => []], $csrf)[0] === 422, 'Only German and English texts exist.');
    authCheck(authRequest($app, 'POST', $path, ['language' => 'de', 'texts' => ['unknown.mail' => ['subject' => 'x']]], $csrf)[0] === 422, 'Unknown mails are rejected.');

    [$status, $saved] = authRequest($app, 'POST', $path, ['language' => 'de', 'texts' => $formal], $csrf);
    $de = $saved['data']['texts']['de'];
    authCheck($status === 200 && $de['appointment.confirmation']['body'] === "Guten Tag {name},\nIhr Termin ist bestätigt." && $de['download.confirm']['newsletter'] === $editor['defaults']['de']['download.confirm']['newsletter'],
        'Edits are stored; an empty field keeps the default.');
    authCheck($saved['data']['texts']['en'] === $editor['defaults']['en'], 'English texts stay untouched.');

    // The download mail uses the stored texts and shows the expiry in the website's time zone.
    $offer = ['version' => 0, 'title' => 'Ratgeber', 'description' => '', 'locale' => 'de-DE', 'requiresEmail' => true, 'published' => true, 'consentText' => 'Einwilligung.'];
    $id = downloadUpload($app, '/api/v1/admin/downloads', $offer, $csrf, ['r.pdf', downloadPdf()])[1]['data']['offers'][0]['id'];
    $request = ['email' => 'anna@example.org', 'consent' => true, 'requestId' => str_repeat('b', 32), 'website' => ''];
    authCheck(authRequest($app, 'POST', "/api/v1/downloads/$id/requests", $request)[0] === 202 && count($sent) === 1, 'The download mail goes out.');
    $mail = $sent[0];
    authCheck($mail->subject === 'Ihr Download: Ratgeber' && str_starts_with($mail->text, "Guten Tag,\n\nSie haben „Ratgeber“ angefordert. Bitte bestätigen Sie:\n\nhttps://shop.example/downloads/confirm#"),
        'Subject and text come from the editor, followed by the link.');
    authCheck(preg_match('/Gültig bis \d{2}\.\d{2}\.\d{4}, \d{2}:\d{2} Uhr\./', $mail->text) === 1 && !str_contains($mail->text, 'UTC'), 'The expiry is local time, without "(UTC)".');
    authCheck(str_contains((string) $mail->html, '<p>Guten Tag,</p><p>Sie haben „Ratgeber“') && str_contains((string) $mail->html, '<a href="https://shop.example/downloads/confirm#'),
        'The HTML part has a paragraph per block and the link.');

    // Booking mails take subject, text and cancel line from the editor; facts stay automatic.
    $texts = $app->getContainer()->get(MailTextService::class);
    $booking = ['typeName' => 'Beratung', 'name' => 'Max', 'locale' => 'de-DE', 'location' => 'Praxis', 'email' => 'max@example.org', 'phone' => '', 'message' => '',
        'startsAt' => new DateTimeImmutable('2026-12-14 09:00', new DateTimeZone('UTC')), 'endsAt' => new DateTimeImmutable('2026-12-14 09:30', new DateTimeZone('UTC')), 'cancelReason' => ''];
    $cancel = ['url' => 'https://shop.example/appointments/cancel#t', 'deadline' => new DateTimeImmutable('2026-12-13 09:00', new DateTimeZone('UTC'))];
    [$subject, $lines] = BookingMailText::compose('confirmation', $booking, $texts->zone(), $cancel, $texts->texts('de-DE'));
    authCheck($subject === 'Ihr Termin: Beratung am Montag, 14.12.2026' && $lines[0] === 'Guten Tag Max,' && $lines[1] === 'Ihr Termin ist bestätigt.'
        && in_array('Wann: Montag, 14.12.2026, 10:00–10:30 Uhr', $lines, true) && end($lines) === 'Absage bis Sonntag, 13.12.2026, 10:00 Uhr unter https://shop.example/appointments/cancel#t',
        'The booking confirmation uses the edited texts with the automatic facts in website time.');
    [, $lines] = BookingMailText::compose('reminder', $booking, $texts->zone(), null, $texts->texts('de-DE'));
    authCheck($lines[1] === 'wir erinnern dich an deinen Termin.' && end($lines) === 'Für eine Absage antworten Sie bitte auf diese E-Mail.', 'Unedited mails keep their defaults; the contact line is edited.');
    [$subject] = BookingMailText::compose('confirmation', [...$booking, 'locale' => 'tr-TR'], $texts->zone(), null, $texts->texts('tr-TR'));
    authCheck(str_starts_with($subject, 'Appointment confirmed: Beratung on Monday, 2026-12-14'), 'Other languages use the English texts.');

    // Saving the defaults (or empty fields) removes the overrides again.
    [, $reset] = authRequest($app, 'POST', $path, ['language' => 'de', 'texts' => ['appointment.confirmation' => $editor['defaults']['de']['appointment.confirmation'],
        'appointment.cancel' => ['link' => '', 'contact' => ''], 'download.confirm' => ['subject' => '', 'body' => '', 'newsletter' => '', 'closing' => '']]], $csrf);
    authCheck($reset['data']['texts']['de'] === $editor['defaults']['de'], 'Restoring the defaults removes every override.');
} finally {
    array_map('unlink', array_filter(glob($directory . '/{,*/,*/*/}*', GLOB_BRACE) ?: [], 'is_file'));
}

// The migration adds the column once and leaves existing settings unchanged.
$connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
$schema = new Schema(); $schema->createTable('cms_website_settings')->addColumn('id', 'integer');
$migration = new Version20261216090000($connection, new NullLogger());
$migration->up($schema); $migration->up($schema);
authCheck($schema->getTable('cms_website_settings')->hasColumn('mail_texts') && !$schema->getTable('cms_website_settings')->getColumn('mail_texts')->getNotnull(),
    'The migration adds a nullable column, also when run twice.');

echo "Mail texts: editor, access, CSRF, validation, overrides in download and booking mails, local expiry, defaults and migration passed.\n";
