<?php

declare(strict_types=1);

use Doctrine\ORM\{EntityManagerInterface, Tools\SchemaTool};
use Vizyon\Feature\Appointment\Model\AppointmentBooking;
use Vizyon\Feature\Appointment\Service\{AppointmentAccess, AvailabilityLoader, BookingRateLimiter, CancelKey, PublicAppointments};
use Vizyon\Feature\Auth\Service\{SessionStore, LoginRateLimiter};
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;
use Vizyon\Feature\Mail\Model\MailMessage;
use Vizyon\Feature\Mail\Service\MailTransport;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-bookings-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php'); $container = $app->getContainer();
$settings = $container->get('settings'); $settings['website_origin'] = 'https://praxis.example';
$container->extend('settings')->setConcrete($settings);
$session = new MemorySession(); $container->extend(SessionStore::class)->setConcrete($session);
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory . '/limits'));
$container->extend(BookingRateLimiter::class)->setConcrete(new BookingRateLimiter($directory . '/bookings'));
$container->extend(CancelKey::class)->setConcrete(new CancelKey($directory . '/secrets'));
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory . '/routing'));
$container->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($directory . '/cms.json'));
$now = new DateTimeImmutable('2026-12-05 10:00', new DateTimeZone('UTC'));
$container->extend(PublicAppointments::class)->setConcrete(new PublicAppointments($container->get(EntityManagerInterface::class),
    $container->get(AppointmentAccess::class), $container->get(AvailabilityLoader::class), function () use (&$now) { return $now; }));
$sent = [];
$container->extend(MailTransport::class)->setConcrete(new class ($sent) implements MailTransport {
    public function __construct(private array &$sent) {}
    public function configured(): bool { return true; }
    public function send(MailMessage $message): void { $this->sent[] = $message; }
});
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$config = ['schemaVersion' => 1, 'revision' => 'bookings', 'general' => [], 'content' => ['home' => ['label' => 'Home', 'order' => 0, 'path' => '/', 'sections' => []]]];
file_put_contents($directory . '/cms.json', json_encode([...$config, 'appointments' => ['enabled' => true]]));
$data = static function (array $response, int $status = 200): array { authCheck($response[0] === $status, "Expected $status: " . json_encode($response[1])); return $response[1]['data']; };
$fails = static function (array $response, int $status, string $message, ?string $code = null): void {
    authCheck($response[0] === $status && ($code === null || ($response[1]['error']['code'] ?? '') === $code), $message . ' Got ' . json_encode($response));
};
$reset = static function () use ($directory): void { foreach (glob($directory . '/bookings/*') ?: [] as $file) unlink($file); };

[, $initial] = authRequest($app, 'GET', '/api/v1/auth/session'); $csrf = ['X-CSRF-Token' => $initial['data']['csrfToken']];
$admin = ['username' => 'termine', 'password' => 'appointment-password', 'fullName' => 'Termin Admin'];
authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
[, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf); $csrf = ['X-CSRF-Token' => $login['data']['csrfToken']];
authRequest($app, 'POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE', 'en-GB'], 'timezone' => 'Europe/Berlin', 'dateFormat' => '', 'timeFormat' => ''], $csrf);
$admin = '/api/v1/admin/appointments';
$setup = $data(authRequest($app, 'GET', $admin));
$data(authRequest($app, 'POST', "$admin/hours", ['revision' => $setup['hours']['revision'], 'intervals' => [['weekday' => 1, 'start' => '09:00', 'end' => '12:00']]], $csrf));
$type = ['version' => 0, 'texts' => ['de-DE' => ['name' => 'Erstgespräch', 'description' => 'Kennenlernen']], 'duration' => 30, 'bufferBefore' => 0, 'bufferAfter' => 0,
    'slotInterval' => 30, 'leadMinutes' => 60, 'windowDays' => 30, 'position' => 0, 'location' => 'Praxis, Raum 2', 'active' => true];
$state = $data(authRequest($app, 'POST', "$admin/types", $type, $csrf)); $typeId = $state['types'][0]['id'];
$state = $data(authRequest($app, 'POST', "$admin/types", [...$type, 'texts' => ['de-DE' => ['name' => 'Ohne Team', 'description' => '']], 'position' => 1], $csrf));
foreach ([['Anna Berg', 'anna@team.example', true], ['Ben Kurz', 'ben@team.example', true], ['Cem Aus', 'cem@team.example', false]] as [$name, $email, $active]) {
    $state = $data(authRequest($app, 'POST', "$admin/staff", ['version' => 0, 'name' => $name, 'email' => $email, 'active' => $active, 'dailyLimit' => null, 'typeIds' => [$typeId], 'userId' => null], $csrf));
}
[$anna, $ben] = [$state['staff'][0]['id'], $state['staff'][1]['id']];

$public = '/api/v1/appointments';
$services = $data(authRequest($app, 'GET', "$public/services?locale=en-GB"))['services'];
authCheck(count($services) === 1 && $services[0]['name'] === 'Erstgespräch' && $services[0]['location'] === 'Praxis, Raum 2', 'Only types with active staff are listed, with fallback to the default language.');
$slots = $data(authRequest($app, 'GET', "$public/slots?service=$typeId&from=2026-12-07&to=2026-12-13"));
authCheck($slots['timezone'] === 'Europe/Berlin' && array_column($slots['days'][0]['slots'], 'start') === ['09:00', '09:30', '10:00', '10:30', '11:00', '11:30'], 'Free slots are listed per local day.');
authCheck(!str_contains(json_encode($slots), 'team.example') && !str_contains(json_encode($slots), 'Anna'), 'Slots name no staff member.');
$fails(authRequest($app, 'GET', "$public/slots?service=$typeId&from=2026-12-07&to=2027-01-20"), 422, 'Ranges are limited.', 'invalid_appointment_range');
$fails(authRequest($app, 'GET', "$public/slots?service=999&from=2026-12-07&to=2026-12-07"), 404, 'Unknown types are not bookable.');

$visitor = ['service' => $typeId, 'start' => '2026-12-07T09:00', 'name' => 'Vera Gast', 'email' => 'vera@visitor.example', 'phone' => '+49 30 123',
    'message' => "Bitte\nrückrufen", 'privacy' => true, 'website' => '', 'locale' => 'de-DE', 'requestId' => str_repeat('a', 32)];
authCheck($data(authRequest($app, 'POST', "$public/bookings", [...$visitor, 'website' => 'https://spam.example']), 201)['booking'] === null, 'The hidden field quietly drops bots.');
$invalid = authRequest($app, 'POST', "$public/bookings", [...$visitor, 'name' => 'V', 'email' => 'nope', 'privacy' => false]);
authCheck($invalid[0] === 422 && array_keys($invalid[1]['error']['fields']) === ['name', 'email', 'privacy'], 'Invalid fields are reported together.');
$booked = $data(authRequest($app, 'POST', "$public/bookings", $visitor), 201)['booking'];
authCheck($booked['start'] === '2026-12-07T09:00' && $booked['status'] === 'confirmed' && !str_contains(json_encode($booked), 'Anna'), 'A visitor books without seeing the staff member.');
authCheck(count($sent) === 2 && $sent[0]->recipient === 'vera@visitor.example' && $sent[1]->recipient === 'anna@team.example', 'The visitor and the first free member are informed.');
$ics = $sent[0]->attachments[0]->content;
authCheck(str_contains($ics, "METHOD:PUBLISH\r\n") && str_contains($ics, "DTSTART:20261207T080000Z\r\n") && str_contains($ics, 'LOCATION:Praxis\, Raum 2'), 'The calendar file is valid UTC.');
authCheck(preg_match('~https://praxis\.example/appointments/cancel#([A-Za-z0-9_-]{43})~', $sent[0]->text, $match) === 1 && !str_contains($sent[0]->text, 'rückrufen'), 'The visitor gets the cancel link but no staff details.');
$token = $match[1];
authCheck(str_contains($sent[1]->text, 'Telefon: +49 30 123') && !str_contains($sent[1]->text, '/appointments/cancel'), 'The member gets contact details but no cancel link.');
authCheck($data(authRequest($app, 'POST', "$public/bookings", $visitor), 201)['booking']['start'] === '2026-12-07T09:00' && count($sent) === 2, 'A repeated request returns the same booking.');
$data(authRequest($app, 'POST', "$public/bookings", [...$visitor, 'email' => 'otto@visitor.example', 'requestId' => null]), 201);
authCheck($sent[3]->recipient === 'ben@team.example', 'The member with fewer bookings that day is assigned.');
$fails(authRequest($app, 'POST', "$public/bookings", [...$visitor, 'email' => 'ida@visitor.example', 'requestId' => null]), 409, 'A full slot is refused.', 'appointment_slot_taken');
$data(authRequest($app, 'POST', "$public/bookings", [...$visitor, 'start' => '2026-12-07T10:00', 'requestId' => null]), 201);
$fails(authRequest($app, 'POST', "$public/bookings", [...$visitor, 'start' => '2026-12-07T10:30', 'requestId' => null]), 429, 'Attempts are limited per address.', 'appointment_rate_limit');
$reset(); $data(authRequest($app, 'POST', "$public/bookings", [...$visitor, 'start' => '2026-12-07T10:30', 'requestId' => null]), 201);
$fails(authRequest($app, 'POST', "$public/bookings", [...$visitor, 'start' => '2026-12-07T11:00', 'requestId' => null]), 422, 'Upcoming bookings are limited per address.', 'appointment_email_limit');
$fails(authRequest($app, 'POST', "$public/bookings", [...$visitor, 'start' => '2026-12-07T09:10', 'email' => 'ida@visitor.example', 'requestId' => null]), 409, 'Starts off the raster are refused.');

$cancel = "$public/bookings/cancel/$token"; $mails = count($sent);
$summary = $data(authRequest($app, 'GET', $cancel));
authCheck($summary['cancellable'] === true && $summary['booking']['service'] === 'Erstgespräch' && $summary['deadline'] === '2026-12-06T09:00', 'The cancel page shows the booking and the deadline.');
authCheck(count($sent) === $mails && $manager->getRepository(AppointmentBooking::class)->count(['status' => 'confirmed']) === 4, 'Reading the cancel page changes nothing.');
$summary = $data(authRequest($app, 'POST', $cancel));
authCheck($summary['booking']['status'] === 'cancelled_by_customer' && $summary['cancellable'] === false && count($sent) === $mails + 2, 'Cancelling informs visitor and member.');
authCheck(str_contains($sent[$mails]->attachments[0]->content, "METHOD:CANCEL\r\n") && str_contains($sent[$mails]->attachments[0]->content, "SEQUENCE:1\r\n"), 'The cancel file removes the event.');
$data(authRequest($app, 'POST', $cancel)); authCheck(count($sent) === $mails + 2, 'Cancelling twice sends nothing new.');
$fails(authRequest($app, 'GET', "$public/bookings/cancel/" . str_repeat('x', 43)), 404, 'Unknown tokens reveal nothing.');

$list = $data(authRequest($app, 'GET', "$admin/bookings?from=2026-12-07&to=2026-12-07"));
authCheck(count($list["bookings"]) === 4 && $list['mail'] === ['configured' => true, 'cancelLinks' => true] && count($list['staff']) === 3, 'The CMS lists bookings with staff and mail state.');
$otto = array_values(array_filter($list['bookings'], static fn (array $item): bool => $item['email'] === 'otto@visitor.example'))[0];
$detail = $data(authRequest($app, 'GET', "$admin/bookings/{$otto['id']}"));
authCheck($otto['staff']['id'] === $ben && array_column($detail['candidates'], 'id') === [$anna], 'A cancelled slot frees its member for reassignment.');
$moved = $data(authRequest($app, 'POST', "$admin/bookings/{$otto['id']}/assign", ['version' => $otto['version'], 'staffId' => $anna], $csrf));
authCheck($moved['booking']['staff']['name'] === 'Anna Berg' && end($sent)->recipient === 'ben@team.example', 'Reassigning informs the new and the previous member.');
$fails(authRequest($app, 'POST', "$admin/bookings/{$otto['id']}/note", ['version' => $otto['version'], 'note' => 'x'], $csrf), 409, 'Stale versions are refused.');
$noted = $data(authRequest($app, 'POST', "$admin/bookings/{$otto['id']}/note", ['version' => $moved['booking']['version'], 'note' => 'Rückruf vorher'], $csrf));
$fails(authRequest($app, 'POST', "$admin/bookings/{$otto['id']}/no-show", ['version' => $noted['booking']['version']], $csrf), 409, 'No-shows need a started appointment.');
$now = new DateTimeImmutable('2026-12-07 08:40', new DateTimeZone('UTC'));
$absent = $data(authRequest($app, 'POST', "$admin/bookings/{$otto['id']}/no-show", ['version' => $noted['booking']['version']], $csrf));
$restored = $data(authRequest($app, 'POST', "$admin/bookings/{$otto['id']}/confirm", ['version' => $absent['booking']['version']], $csrf));
$mails = count($sent);
$cancelled = $data(authRequest($app, 'POST', "$admin/bookings/{$otto['id']}/cancel", ['version' => $restored['booking']['version']], $csrf));
authCheck($cancelled['booking']['status'] === 'cancelled_by_staff' && $cancelled['booking']['note'] === 'Rückruf vorher' && count($sent) === $mails + 1 && end($sent)->recipient === 'otto@visitor.example', 'Cancelling in the CMS informs the visitor.');
$late = array_values(array_filter($list['bookings'], static fn (array $item): bool => $item['start'] === '2026-12-07T10:00'))[0];
authCheck($late['status'] === 'confirmed', 'Fixture booking stays confirmed.');
file_put_contents($directory . '/cms.json', json_encode($config));
$fails(authRequest($app, 'GET', "$public/services?locale=de-DE"), 404, 'A disabled module offers nothing.', 'appointments_disabled');
echo "Appointment bookings: services, slots, booking, limits, e-mails, cancellation and CMS actions passed.\n";
