<?php

declare(strict_types=1);

use Doctrine\ORM\{EntityManagerInterface, Tools\SchemaTool};
use Slim\Psr7\Factory\ServerRequestFactory;
use Vizyon\Feature\Appointment\Model\AppointmentStaffFeed;
use Vizyon\Feature\Appointment\Service\{AppointmentAccess, AvailabilityLoader, BookingRateLimiter, CancelKey, PublicAppointments, StaffFeeds};
use Vizyon\Feature\Auth\Service\{SessionStore, LoginRateLimiter};
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;
use Vizyon\Feature\Mail\Model\MailMessage;
use Vizyon\Feature\Mail\Service\{MailOutbox, MailTransport};

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-feeds-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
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
$catalog = static fn (bool $enabled) => file_put_contents($directory . '/cms.json', json_encode(['schemaVersion' => 1, 'revision' => 'r', 'general' => [],
    'content' => ['home' => ['label' => 'Home', 'order' => 0, 'path' => '/', 'sections' => []]], 'appointments' => ['enabled' => $enabled]]));
$catalog(true);
$data = static function (array $response, int $status = 200): array { authCheck($response[0] === $status, "Expected $status: " . json_encode($response[1])); return $response[1]['data']; };
$fetch = static function (string $url) use ($app): array {
    $response = $app->handle((new ServerRequestFactory())->createServerRequest('GET', (string) parse_url($url, PHP_URL_PATH)));
    return [$response->getStatusCode(), (string) $response->getBody(), $response];
};

[, $initial] = authRequest($app, 'GET', '/api/v1/auth/session'); $csrf = ['X-CSRF-Token' => $initial['data']['csrfToken']];
$account = ['username' => 'termine', 'password' => 'appointment-password', 'fullName' => 'Termin Admin'];
authRequest($app, 'POST', '/api/v1/auth/setup', $account, $csrf);
[, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $account, $csrf); $csrf = ['X-CSRF-Token' => $login['data']['csrfToken']];
authRequest($app, 'POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE'], 'timezone' => 'Europe/Berlin', 'dateFormat' => '', 'timeFormat' => ''], $csrf);
$admin = '/api/v1/admin/appointments'; $public = '/api/v1/appointments';
$setup = $data(authRequest($app, 'GET', $admin));
$data(authRequest($app, 'POST', "$admin/hours", ['revision' => $setup['hours']['revision'], 'intervals' => [['weekday' => 1, 'start' => '09:00', 'end' => '12:00']]], $csrf));
$state = $data(authRequest($app, 'POST', "$admin/types", ['version' => 0, 'texts' => ['de-DE' => ['name' => 'Erstgespräch', 'description' => '']], 'duration' => 30,
    'bufferBefore' => 0, 'bufferAfter' => 0, 'slotInterval' => 30, 'leadMinutes' => 60, 'windowDays' => 30, 'position' => 0, 'location' => 'Praxis, Raum 2', 'active' => true], $csrf));
$typeId = $state['types'][0]['id'];
$state = $data(authRequest($app, 'POST', "$admin/staff", ['version' => 0, 'name' => 'Anna Berg', 'email' => 'anna@team.example', 'active' => true, 'dailyLimit' => null, 'typeIds' => [$typeId], 'userId' => null], $csrf));
$staff = $state['staff'][0]; $staffId = $staff['id'];
authCheck(array_key_exists('feedUrl', $staff) && $staff['feedUrl'] === null, 'A staff member has no calendar address until one is created.');
$visitor = ['service' => $typeId, 'name' => 'Vera Gast', 'email' => 'vera@visitor.example', 'phone' => '+49 30 123', 'message' => 'Bitte Rückruf',
    'privacy' => true, 'website' => '', 'locale' => 'de-DE', 'requestId' => null];
$book = static function (string $start, string $email, string $name) use ($app, $data, $public, $visitor, $directory): array {
    foreach (glob($directory . '/bookings/*') ?: [] as $file) unlink($file);
    return $data(authRequest($app, 'POST', "$public/bookings", [...$visitor, 'start' => $start, 'email' => $email, 'name' => $name]), 201);
};
$book('2026-12-07T09:00', 'vera@visitor.example', 'Vera Gast'); $book('2026-12-07T10:00', 'otto@visitor.example', 'Otto, Semikolon; Gast');

// Creating an address keeps the staff version, so an open staff form stays valid.
$state = $data(authRequest($app, 'POST', "$admin/staff/$staffId/feed", [], $csrf)); $member = $state['staff'][0];
authCheck(preg_match('~\Ahttps://praxis\.example/api/v1/appointments/feeds/[A-Za-z0-9_-]{43}\.ics\z~', (string) $member['feedUrl']) === 1, 'The address is absolute and secret.');
authCheck($member['version'] === $staff['version'], 'A new address does not change the staff version.');
$url = $member['feedUrl'];
[$status, $body, $response] = $fetch($url);
authCheck($status === 200 && str_starts_with($response->getHeaderLine('Content-Type'), 'text/calendar'), 'The feed is served as iCalendar.');
authCheck($response->getHeaderLine('Cache-Control') === 'no-store' && $response->getHeaderLine('Referrer-Policy') === 'no-referrer', 'The feed is never cached.');
authCheck(str_contains($body, "BEGIN:VCALENDAR\r\n") && str_contains($body, "X-WR-CALNAME:Termine Anna Berg\r\n") && substr_count($body, 'BEGIN:VEVENT') === 2, 'Both bookings are listed.');
authCheck(str_contains($body, "SUMMARY:Erstgespräch: Vera Gast\r\n") && str_contains($body, 'SUMMARY:Erstgespräch: Otto\, Semikolon\; Gast'), 'Summaries are escaped.');
authCheck(str_contains($body, 'DTSTART:20261207T080000Z') && str_contains($body, 'LOCATION:Praxis\, Raum 2'), 'Times are UTC and the location is included.');
$unfolded = str_replace("\r\n ", '', $body);
authCheck(preg_match('~DESCRIPTION:Kontakt und Nachricht im CMS: https://praxis\.example/admin#appointments/bookings/\d+~', $unfolded) === 1, 'Each event links to its booking in the CMS.');
authCheck(!str_contains($unfolded, 'vera@visitor.example') && !str_contains($unfolded, '+49') && !str_contains($unfolded, 'Rückruf'), 'Contact data and messages stay out of the feed.');
authCheck(preg_match('~UID:appointment-feed-[a-f0-9]{24}@praxis\.example~', $body) === 1, 'Feed events have their own stable UIDs.');

// Cancelled bookings disappear; a cancel token is no feed token.
$bookings = $data(authRequest($app, 'GET', "$admin/bookings?from=2026-12-07&to=2026-12-07"))['bookings'];
$otto = array_values(array_filter($bookings, static fn (array $item): bool => $item['email'] === 'otto@visitor.example'))[0];
$data(authRequest($app, 'POST', "$admin/bookings/{$otto['id']}/cancel", ['version' => $otto['version'], 'reason' => ''], $csrf));
authCheck(substr_count($fetch($url)[1], 'BEGIN:VEVENT') === 1, 'Cancelled bookings leave the feed.');
preg_match('~/appointments/cancel#([A-Za-z0-9_-]{43})~', $sent[0]->text, $match);
authCheck($fetch("$public/feeds/{$match[1]}.ics")[0] === 404, 'A cancel token does not open a feed.');
authCheck($fetch("$public/feeds/" . str_repeat('A', 43) . '.ics')[0] === 404, 'Unknown tokens are refused.');

// A new address replaces the old one; deleting ends the subscription; the module switch applies.
$renewed = $data(authRequest($app, 'POST', "$admin/staff/$staffId/feed", [], $csrf))['staff'][0]['feedUrl'];
authCheck($renewed !== $url && $fetch($url)[0] === 404 && $fetch($renewed)[0] === 200, 'Only the newest address works.');
$catalog(false); authCheck($fetch($renewed)[0] === 404, 'Feeds are off while appointments are disabled.'); $catalog(true);
$now = new DateTimeImmutable('2027-02-01 10:00', new DateTimeZone('UTC'));
authCheck(substr_count($fetch($renewed)[1], 'BEGIN:VEVENT') === 0, 'Bookings older than 30 days leave the feed.');
$now = new DateTimeImmutable('2026-12-05 10:00', new DateTimeZone('UTC'));
$state = $data(authRequest($app, 'POST', "$admin/staff/$staffId/feed/delete", [], $csrf));
authCheck($state['staff'][0]['feedUrl'] === null && $fetch($renewed)[0] === 404, 'Deleting ends the subscription.');
$data(authRequest($app, 'POST', "$admin/staff/$staffId/feed", [], $csrf)); $manager->clear();
$version = $data(authRequest($app, 'GET', $admin))['staff'][0]['version'];
$data(authRequest($app, 'POST', "$admin/staff/$staffId/delete", ['version' => $version], $csrf)); $manager->clear();
authCheck($manager->getRepository(AppointmentStaffFeed::class)->count([]) === 0, 'Deleting a staff member deletes the address.');
$missing = authRequest($app, 'POST', "$admin/staff/999/feed", [], $csrf);
authCheck($missing[0] === 404 && $missing[1]['error']['code'] === 'appointment_staff_not_found', 'Unknown staff members are reported.');
authCheck(authRequest($app, 'POST', "$admin/staff/$staffId/feed", [])[0] === 403, 'Writes need the CSRF token.');

// Without WEBSITE_ORIGIN there is no absolute address to subscribe to.
$noOrigin = new StaffFeeds($manager, $container->get(AppointmentAccess::class), $container->get(\Vizyon\Feature\Appointment\Service\AppointmentWriter::class),
    $container->get(CancelKey::class), $container->get(PublicAppointments::class), '', '');
authCheck($noOrigin->urls() === [], 'No addresses are shown without an origin.');
echo "Appointment feeds: secret addresses, contents, privacy, renewal, deletion and module switch passed.\n";
