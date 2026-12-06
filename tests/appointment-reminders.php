<?php

declare(strict_types=1);

use Doctrine\ORM\{EntityManagerInterface, Tools\SchemaTool};
use Vizyon\Feature\Appointment\Model\AppointmentBooking;
use Vizyon\Feature\Appointment\Service\{AppointmentAccess, AppointmentMailTask, AvailabilityLoader, BookingRateLimiter, CancelKey, PublicAppointments};
use Vizyon\Feature\Auth\Service\{SessionStore, LoginRateLimiter};
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;
use Vizyon\Feature\Mail\Controller\MailSendCommand;
use Vizyon\Feature\Mail\Model\{MailMessage, OutboxMail};
use Vizyon\Feature\Mail\Service\{MailOutbox, MailTransport};

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-reminders-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php'); $container = $app->getContainer();
$settings = $container->get('settings'); $settings['website_origin'] = 'https://praxis.example';
$container->extend('settings')->setConcrete($settings);
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory . '/limits'));
$container->extend(BookingRateLimiter::class)->setConcrete(new BookingRateLimiter($directory . '/bookings'));
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory . '/routing'));
$container->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($directory . '/cms.json'));
$container->extend(CancelKey::class)->setConcrete(new CancelKey($directory . '/secrets'));
$now = new DateTimeImmutable('2026-12-05 10:00', new DateTimeZone('UTC')); $clock = function () use (&$now) { return $now; };
$manager = $container->get(EntityManagerInterface::class);
$container->extend(PublicAppointments::class)->setConcrete(new PublicAppointments($manager, $container->get(AppointmentAccess::class), $container->get(AvailabilityLoader::class), $clock));
$sent = [];
$transport = new class ($sent) implements MailTransport {
    public function __construct(private array &$sent) {}
    public function configured(): bool { return true; }
    public function send(MailMessage $message): void { $this->sent[] = $message; }
};
$container->extend(MailTransport::class)->setConcrete($transport);
$container->extend(MailOutbox::class)->setConcrete(new MailOutbox($manager, $transport, $clock));
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
file_put_contents($directory . '/cms.json', json_encode(['schemaVersion' => 1, 'revision' => 'r', 'general' => [],
    'content' => ['home' => ['label' => 'Home', 'order' => 0, 'path' => '/', 'sections' => []]], 'appointments' => ['enabled' => true]]));
$data = static function (array $response, int $status = 200): array { authCheck($response[0] === $status, "Expected $status: " . json_encode($response[1])); return $response[1]['data']; };
$fails = static function (array $response, int $status, string $message, ?string $code = null): void {
    authCheck($response[0] === $status && ($code === null || ($response[1]['error']['code'] ?? '') === $code), $message . ' Got ' . json_encode($response));
};
$task = static function () use ($container, $directory): string {
    $output = fopen('php://memory', 'w+b');
    $code = (new MailSendCommand($container->get(MailOutbox::class), $directory . '/mail', $container->get('mail.tasks')))->run([], $output);
    rewind($output); authCheck($code === 0, 'mail:send must succeed.'); return (string) stream_get_contents($output);
};
$token = static fn (MailMessage $mail): ?string => preg_match('~/appointments/cancel#([A-Za-z0-9_-]{43})~', $mail->text, $match) === 1 ? $match[1] : null;

[, $initial] = authRequest($app, 'GET', '/api/v1/auth/session'); $csrf = ['X-CSRF-Token' => $initial['data']['csrfToken']];
$account = ['username' => 'termine', 'password' => 'appointment-password', 'fullName' => 'Termin Admin'];
authRequest($app, 'POST', '/api/v1/auth/setup', $account, $csrf);
[, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $account, $csrf); $csrf = ['X-CSRF-Token' => $login['data']['csrfToken']];
authRequest($app, 'POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE'], 'timezone' => 'Europe/Berlin', 'dateFormat' => '', 'timeFormat' => ''], $csrf);
$admin = '/api/v1/admin/appointments'; $public = '/api/v1/appointments';
$setup = $data(authRequest($app, 'GET', $admin));
$data(authRequest($app, 'POST', "$admin/hours", ['revision' => $setup['hours']['revision'], 'intervals' => [['weekday' => 1, 'start' => '09:00', 'end' => '12:00']]], $csrf));
$state = $data(authRequest($app, 'POST', "$admin/types", ['version' => 0, 'texts' => ['de-DE' => ['name' => 'Erstgespräch', 'description' => '']], 'duration' => 30,
    'bufferBefore' => 0, 'bufferAfter' => 0, 'slotInterval' => 30, 'leadMinutes' => 60, 'windowDays' => 30, 'position' => 0, 'location' => 'Praxis', 'active' => true], $csrf));
$typeId = $state['types'][0]['id'];
$data(authRequest($app, 'POST', "$admin/staff", ['version' => 0, 'name' => 'Anna Berg', 'email' => 'anna@team.example', 'active' => true, 'dailyLimit' => null, 'typeIds' => [$typeId], 'userId' => null], $csrf));
authCheck(count($container->get('mail.tasks')) === 1 && $container->get('mail.tasks')[0] instanceof AppointmentMailTask, 'mail:send runs the appointment task.');

// Settings: defaults, validation, saving and conflicts.
$rules = $data(authRequest($app, 'GET', $admin))['settings'];
authCheck(array_intersect_key($rules, array_flip(['cancelHours', 'reminderHours', 'retentionMonths', 'openPerEmail', 'version', 'cancelLinks']))
    === ['cancelHours' => 24, 'reminderHours' => 48, 'retentionMonths' => 6, 'openPerEmail' => 3, 'version' => 0, 'cancelLinks' => true], 'Defaults apply before the first save.');
$invalid = authRequest($app, 'POST', "$admin/settings", ['version' => 0, 'cancelHours' => 500, 'reminderHours' => -1, 'retentionMonths' => 0, 'openPerEmail' => 2], $csrf);
authCheck($invalid[0] === 422 && array_keys($invalid[1]['error']['fields']) === ['cancelHours', 'reminderHours', 'retentionMonths'], 'Rules outside their range are reported together.');
$values = ['cancelHours' => 12, 'reminderHours' => 36, 'retentionMonths' => 1, 'openPerEmail' => 1];
$saved = $data(authRequest($app, 'POST', "$admin/settings", ['version' => 0, ...$values], $csrf))['settings'];
authCheck($saved['version'] === 1 && $saved['cancelHours'] === 12, 'Saving answers with the fresh state.');
$fails(authRequest($app, 'POST', "$admin/settings", ['version' => 0, ...$values], $csrf), 409, 'A stale settings form is refused.', 'appointment_conflict');

// Bookings follow the saved rules.
$visitor = ['service' => $typeId, 'start' => '2026-12-07T09:00', 'name' => 'Vera Gast', 'email' => 'vera@visitor.example', 'phone' => '', 'message' => '',
    'privacy' => true, 'website' => '', 'locale' => 'de-DE', 'requestId' => null];
$book = static function (string $start, string $email) use ($app, $data, $public, $visitor, $directory): array {
    foreach (glob($directory . '/bookings/*') ?: [] as $file) unlink($file);
    return $data(authRequest($app, 'POST', "$public/bookings", [...$visitor, 'start' => $start, 'email' => $email]), 201);
};
$book('2026-12-07T09:00', 'vera@visitor.example'); $veraToken = $token($sent[0]);
authCheck(str_contains($sent[0]->text, 'Absagen bis Sonntag, 06.12.2026, 21:00 Uhr'), 'The confirmation uses the saved cancel deadline.');
authCheck($data(authRequest($app, 'GET', "$public/bookings/cancel/$veraToken"))['deadline'] === '2026-12-06T21:00', 'The cancel page uses the saved deadline.');
$limit = authRequest($app, 'POST', "$public/bookings", [...$visitor, 'start' => '2026-12-07T09:30']);
authCheck($limit[0] === 422 && str_contains($limit[1]['error']['message'], 'bereits 1 Termin gebucht'), 'The saved limit per address applies.');
$book('2026-12-07T10:00', 'otto@visitor.example'); $book('2026-12-07T09:30', 'old@visitor.example');
$manager->createQuery('UPDATE ' . AppointmentBooking::class . " b SET b.cancelSeed = NULL WHERE b.email = 'old@visitor.example'")->execute(); $manager->clear();
authCheck(str_contains($task(), 'Appointments: 0 reminders queued, 0 bookings anonymized.'), 'Nothing is due yet.');

// Reminders: due 36 hours ahead, once, with the same cancel link; none for bookings made after their reminder time.
$now = new DateTimeImmutable('2026-12-05 21:00', new DateTimeZone('UTC'));
$book('2026-12-07T11:00', 'ida@visitor.example');
$before = count($sent);
authCheck(str_contains($task(), 'Appointments: 3 reminders queued'), 'Due reminders are queued: 09:00, 09:30 and 10:00.');
$reminders = array_slice($sent, $before);
authCheck(array_map(static fn (MailMessage $mail): string => $mail->recipient, $reminders) === ['vera@visitor.example', 'old@visitor.example', 'otto@visitor.example'], 'Reminders go to the visitors in start order.');
authCheck(str_starts_with($reminders[0]->subject, 'Erinnerung: Erstgespräch') && $reminders[0]->attachments === [] && $token($reminders[0]) === $veraToken && str_contains($reminders[0]->text, 'Bei: Anna Berg'), 'The reminder repeats the cancel link, without a calendar file.');
authCheck($token($reminders[1]) === null && str_contains($reminders[1]->text, 'antworten Sie bitte auf diese E-Mail'), 'Bookings without a seed get the contact line instead.');
authCheck(str_contains($task(), 'Appointments: 0 reminders queued'), 'A reminder goes out once.');
$now = new DateTimeImmutable('2026-12-06 10:00', new DateTimeZone('UTC'));
$book('2026-12-07T11:30', 'late@visitor.example'); $before = count($sent);
authCheck(str_contains($task(), 'Appointments: 1 reminders queued') && $sent[$before]->recipient === 'ida@visitor.example', 'Only the booking made before its reminder time is reminded.');
$late = $manager->getRepository(AppointmentBooking::class)->findOneBy(['email' => 'late@visitor.example']);
authCheck($late->view(new DateTimeZone('UTC'))['remindedAt'] !== null, 'A booking made after its reminder time is marked and never reminded.');
$data(authRequest($app, 'POST', "$public/bookings/cancel/$veraToken"));

// Cancelling in the CMS with a reason.
$ida = $manager->getRepository(AppointmentBooking::class)->findOneBy(['email' => 'ida@visitor.example']);
$fails(authRequest($app, 'POST', "$admin/bookings/{$ida->id()}/cancel", ['version' => $ida->version(), 'reason' => str_repeat('x', 501)], $csrf), 422, 'Reasons are limited.');
$detail = $data(authRequest($app, 'POST', "$admin/bookings/{$ida->id()}/cancel", ['version' => $ida->version(), 'reason' => "Krankheit\nBitte neu buchen"], $csrf));
authCheck($detail['booking']['cancelReason'] === "Krankheit\nBitte neu buchen" && str_contains(end($sent)->text, "Begründung: Krankheit\nBitte neu buchen"), 'The visitor gets the reason.');

// Metrics count by appointment day.
$now = new DateTimeImmutable('2026-12-07 12:00', new DateTimeZone('UTC'));
$otto = $manager->getRepository(AppointmentBooking::class)->findOneBy(['email' => 'otto@visitor.example']);
$data(authRequest($app, 'POST', "$admin/bookings/{$otto->id()}/no-show", ['version' => $otto->version()], $csrf));
$metrics = $data(authRequest($app, 'GET', "$admin/bookings/metrics?from=2026-12-07&to=2026-12-07"));
authCheck($metrics['summary'] === ['total' => 5, 'held' => 2, 'upcoming' => 0, 'noShow' => 1, 'cancelledByCustomer' => 1, 'cancelledByStaff' => 1, 'noShowRate' => 33.3, 'cancellationRate' => 40]
    && $metrics['types'][0]['name'] === 'Erstgespräch' && $metrics['timezone'] === 'Europe/Berlin', 'Metrics count statuses and rates. Got ' . json_encode($metrics));
$fails(authRequest($app, 'GET', "$admin/bookings/metrics?from=2026-12-07&to=2028-01-01"), 422, 'Metric ranges are limited.', 'invalid_appointment_range');

// Anonymization after the retention period; e-mails of the period are deleted, statistics stay.
$now = new DateTimeImmutable('2027-01-08 12:00', new DateTimeZone('UTC'));
authCheck(str_contains($task(), '5 bookings anonymized.'), 'Bookings that ended before the cutoff are anonymized.');
$manager->clear(); // mail:send runs in its own process; the bulk update bypasses this request's identity map.
$list = $data(authRequest($app, 'GET', "$admin/bookings?from=2026-12-07&to=2026-12-07"))['bookings'];
authCheck(array_unique(array_map(static fn (array $item): string => $item['name'] . $item['email'] . $item['cancelReason'], $list)) === [''] && $list[0]['anonymized'] === true, 'Contact data and reasons are removed.');
authCheck($manager->getRepository(OutboxMail::class)->count([]) === 0, 'Sent appointment e-mails of the period are deleted.');
authCheck($data(authRequest($app, 'GET', "$admin/bookings/metrics?from=2026-12-07&to=2026-12-07"))['summary']['total'] === 5, 'Statistics keep anonymized bookings.');
authCheck(str_contains($task(), '0 bookings anonymized.'), 'Anonymization runs once.');
echo "Appointment rules: settings, deadlines, limits, reminders, reasons, metrics and anonymization passed.\n";
