<?php

declare(strict_types=1);

use App\Migrations\{Version20261231090000, Version20270102100000};
use Doctrine\DBAL\{DriverManager, Schema\Schema};
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Psr\Log\NullLogger;
use Vizyon\Feature\Mail\Controller\MailFeedbackController;
use Vizyon\Feature\Mail\Model\{DeliveryEvent, MailMessage, MailSuppression};
use Vizyon\Feature\Mail\Service\{MailjetFeedback, MailOutbox, Suppressions};
use Vizyon\Shared\Http\JsonResponder;

/** Reports of the sending service: Mailjet's format, the secret address, the list of dead addresses and what funnel contacts do with it. */
$token = str_repeat('t0Ken_-A', 5);
require __DIR__ . '/Feature/Download/setup.php';

$mailjet = new MailjetFeedback();
$event = static fn (string $type, string $email, array $more = []): array => ['event' => $type, 'time' => 1430812195, 'email' => $email, 'MessageID' => 1] + $more;
$events = $mailjet->events(json_encode([
    $event('sent', 'ok@example.org'), $event('open', 'ok@example.org'),
    $event('bounce', 'Weg@Example.org', ['hard_bounce' => true, 'error' => 'user unknown', 'error_related_to' => 'recipient']),
    $event('bounce', 'voll@example.org', ['hard_bounce' => false, 'error' => 'mailbox full']),
    $event('blocked', 'gesperrt@example.org', ['error_related_to' => 'recipient', 'error' => 'preblocked']),
    $event('blocked', 'inhalt@example.org', ['error_related_to' => 'content', 'error' => 'spam content']),
    $event('spam', 'aerger@example.org', ['source' => 'JMRPP']), $event('unsub', 'raus@example.org'), $event('spam', 'keine adresse'),
]));
authCheck(array_map(fn (DeliveryEvent $e) => [$e->email, $e->kind], $events) === [['weg@example.org', 'bounced'], ['gesperrt@example.org', 'bounced'],
    ['aerger@example.org', 'complained'], ['raus@example.org', 'unsubscribed']], 'Only permanent bounces, recipient blocks, complaints and unsubscribes need a reaction.');
authCheck($events[0]->reason === 'Mailjet bounce: user unknown', 'The reason names the service and its error.');
authCheck(count($mailjet->events(json_encode($event('spam', 'a@example.org')))) === 1, 'A single event without a list is read as well.');
foreach (['kein json', '"text"', '[{"email":"a@example.org"}]'] as $bad) {
    try { $mailjet->events($bad); authCheck(false, 'A foreign body must be rejected.'); } catch (InvalidArgumentException) {}
}

$connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
$schema = new Schema(); $migration = new Version20261231090000($connection, new NullLogger()); $migration->up($schema);
$before = clone $schema; $migration->up($schema);
$comparator = $connection->createSchemaManager()->createComparator();
authCheck($comparator->compareSchemas($before, $schema)->isEmpty(), 'The migration must resume safely.');
$hint = new Version20270102100000($connection, new NullLogger()); $hint->up($schema); $hint->up($schema);

$directory = sys_get_temp_dir() . '/vizyon-mail-feedback-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
$sent = []; $app = downloadApp($directory, $sent);
$manager = $app->getContainer()->get(EntityManagerInterface::class);
authCheck(downloadRaw($app, 'POST', "/api/v1/mail/feedback/$token", '[]')[0] === 404, 'Without MAIL_FEEDBACK_TOKEN the address does not exist.');
// Test settings drop everything read from the environment, so the secret is set on the controller.
$app->getContainer()->extend(MailFeedbackController::class)->setConcrete(new MailFeedbackController($mailjet,
    $app->getContainer()->get(Suppressions::class), new JsonResponder(), $token));
$entity = (new SchemaTool($manager))->getSchemaFromMetadata([$manager->getClassMetadata(MailSuppression::class)]);
$diff = $comparator->compareSchemas($schema, $entity);
authCheck($diff->getAlteredTables() === [] && $diff->getCreatedTables() === [], 'The migration must match the MailSuppression mapping.');
$post = static fn (string $path, string $body): array => downloadRaw($app, 'POST', $path, $body);
$url = "/api/v1/mail/feedback/$token";
$offer = ['version' => 0, 'title' => 'Ratgeber Garten', 'description' => '', 'locale' => 'de-DE', 'requiresEmail' => true, 'published' => true,
    'consentText' => 'Wir senden dir den Link.', 'newsletterText' => 'Ja, ich möchte den Newsletter.'];

try {
    $csrf = downloadAdmin($app);
    $id = downloadUpload($app, '/api/v1/admin/downloads', $offer, $csrf, ['ratgeber.pdf', downloadPdf()])[1]['data']['offers'][0]['id'];
    foreach (['anna@example.org' => 1, 'ben@example.org' => 2] as $email => $round) {
        authRequest($app, 'POST', "/api/v1/downloads/$id/requests", ['email' => $email, 'consent' => true, 'newsletter' => true, 'requestId' => str_repeat((string) $round, 32), 'website' => '']);
        preg_match('~#([A-Za-z0-9_-]{43})~', end($sent)->text, $match); downloadRaw($app, 'POST', "/api/v1/downloads/links/{$match[1]}", '{}');
    }
    authCheck($post('/api/v1/mail/feedback/' . str_repeat('x', 40), '[]')[0] === 404, 'A wrong secret finds no address.');
    authCheck($post($url, 'kein json')[0] === 422, 'A body in another format is refused.');
    [$status, , $body] = $post($url, json_encode([$event('spam', 'Anna@example.org'), $event('bounce', 'ben@example.org', ['hard_bounce' => true, 'error' => 'user unknown']), $event('sent', 'x@example.org')]));
    authCheck($status === 200 && json_decode($body, true)['data']['recorded'] === 2, 'Events that need a reaction are recorded.');
    $contacts = array_column(authRequest($app, 'GET', '/api/v1/admin/downloads/contacts')[1]['data']['contacts'], null, 'email');
    authCheck($contacts['anna@example.org']['unsubscribedAt'] !== null && !$contacts['anna@example.org']['newsletter'], 'A spam complaint withdraws the consent of the contact.');
    authCheck($contacts['ben@example.org']['unsubscribedAt'] === null, 'A bounce is no unsubscribe.');
    $suppressions = $app->getContainer()->get(Suppressions::class);
    authCheck($suppressions->blocked('BEN@example.org') && !$suppressions->blocked('anna@example.org') && !$suppressions->blocked('neu@example.org'), 'Only a bounced address is blocked for all e-mails.');
    $post($url, json_encode($event('unsub', 'ben@example.org')));
    authCheck($suppressions->blocked('ben@example.org'), 'A later, weaker report does not lift a bounce.');
    $outbox = $app->getContainer()->get(MailOutbox::class); $count = count($sent);
    $dead = $outbox->queue(new MailMessage('download.series', 'ben@example.org', '', 'Tag 2', 'Hallo'));
    $alive = $outbox->queue(new MailMessage('download.series', 'anna@example.org', '', 'Tag 2', 'Hallo')); $manager->flush();
    $outbox->deliverNow($dead, $alive);
    authCheck(count($sent) === $count + 1 && end($sent)->recipient === 'anna@example.org' && $outbox->status()['counts']['failed'] === 1, 'Nothing is sent to a bounced address; the e-mail ends as failed.');
} finally {
    exec('rm -rf ' . escapeshellarg($directory));
}
echo "Mail feedback: Mailjet events, migration, secret address, suppression list, funnel contacts and outbox passed.\n";
