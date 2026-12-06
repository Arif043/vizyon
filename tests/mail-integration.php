<?php

declare(strict_types=1);

use Vizyon\Feature\Mail\Model\{MailAttachment, MailMessage, MailSettings, OutboxMail};
use Vizyon\Feature\Mail\Service\{MailOutbox, SmtpTransport};
use Vizyon\Shared\Persistence\{EntityManagerFactory, MigrationFactory};

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$url = getenv('TEST_DATABASE_URL') ?: '';
$smtpHost = getenv('TEST_SMTP_HOST') ?: '';
$apiPort = getenv('TEST_SMTP_API_PORT') ?: '8025';
authCheck(str_starts_with($url, 'mysql://') && str_ends_with(parse_url($url, PHP_URL_PATH) ?: '', '_test'), 'Requires TEST_DATABASE_URL with a MySQL/MariaDB database ending in _test.');
authCheck(in_array($smtpHost, ['127.0.0.1', 'localhost'], true), 'Requires TEST_SMTP_HOST with a local Mailpit (see docs/DEVELOPMENT.md).');

/** Reads Mailpit's HTTP API on the local test host. */
function mailpit(string $apiHost, string $port, string $path): array
{
    $body = file_get_contents('http://' . $apiHost . ':' . $port . '/api/v1/' . $path);
    authCheck($body !== false, 'Mailpit API is not reachable.');
    return json_decode($body, true, 512, JSON_THROW_ON_ERROR);
}

$prefix = 'mail_' . bin2hex(random_bytes(4)) . '_';
$settings = ['database_url' => $url, 'database_read_url' => '', 'table_prefix' => $prefix];
$manager = EntityManagerFactory::create($settings);
$connection = $manager->getConnection();
$schema = $connection->createSchemaManager();
foreach ($schema->listTableNames() as $name) {
    if (str_starts_with($name, $prefix)) throw new RuntimeException('Test namespace collision; no changes were made.');
}
$subject = 'Termin bestätigt ' . bin2hex(random_bytes(4));
try {
    MigrationFactory::migrate($manager);
    $smtp = new MailSettings($smtpHost, (int) (getenv('TEST_SMTP_PORT') ?: 1025), '', '', 'none', 'termine@example.org', 'Vizyon Termine');
    $outbox = new MailOutbox($manager, new SmtpTransport($smtp));
    $calendar = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nMETHOD:REQUEST\r\nEND:VCALENDAR\r\n";
    $mail = $outbox->queue(new MailMessage('appointment.confirmation', 'gast@example.org', 'Gäste Müller', $subject,
        "Hallo Frau Müller,\nIhr Termin ist bestätigt.", '<p>Hallo Frau Müller</p>', [new MailAttachment('termin.ics', 'text/calendar', $calendar)]));
    $manager->flush();
    $outbox->deliverNow($mail);
    $manager->clear();
    authCheck($outbox->status()['counts']['sent'] === 1, 'The e-mail must be marked as sent in MariaDB.');

    $found = mailpit($smtpHost, $apiPort, 'search?query=' . rawurlencode('subject:"' . $subject . '"'))['messages'] ?? [];
    authCheck(count($found) === 1, 'Mailpit must have received exactly one e-mail.');
    $message = mailpit($smtpHost, $apiPort, 'message/' . $found[0]['ID']);
    authCheck($message['Subject'] === $subject && $message['To'][0]['Name'] === 'Gäste Müller', 'Subject and recipient must arrive in UTF-8.');
    authCheck(str_contains($message['Text'], 'Ihr Termin ist bestätigt.') && str_contains($message['HTML'], 'Frau Müller'), 'Text and HTML parts must arrive.');
    $attachment = $message['Attachments'][0] ?? [];
    authCheck(($attachment['FileName'] ?? '') === 'termin.ics' && str_starts_with($attachment['ContentType'] ?? '', 'text/calendar'), 'The calendar file must arrive as text/calendar.');
    $raw = file_get_contents('http://' . $smtpHost . ':' . $apiPort . '/api/v1/message/' . $found[0]['ID'] . '/raw');
    authCheck(is_string($raw) && str_contains($raw, 'method=REQUEST') && !str_contains($raw, 'X-Mailer: PHPMailer'), 'The calendar method must be announced and PHPMailer hidden.');

    $race = $outbox->queue(new MailMessage('test.race', 'race@example.org', '', 'Race', 'Race'));
    $manager->flush();
    $other = EntityManagerFactory::create($settings);
    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $claims = [$manager->getRepository(OutboxMail::class)->claim($race->id(), $now), $other->getRepository(OutboxMail::class)->claim($race->id(), $now)];
    $other->getConnection()->close();
    authCheck($claims === [true, false], 'Only one MariaDB connection may claim an e-mail.');
} finally {
    $tables = array_values(array_filter($schema->listTables(), static fn ($table) => str_starts_with($table->getName(), $prefix)));
    foreach ((new Doctrine\DBAL\Schema\Schema($tables))->toDropSql($connection->getDatabasePlatform()) as $sql) $connection->executeStatement($sql);
    $connection->close();
}
echo "Mail integration: MariaDB outbox, SMTP delivery to Mailpit with UTF-8, HTML, calendar attachment and single claim passed; test tables removed.\n";
