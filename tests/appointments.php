<?php

declare(strict_types=1);

use Doctrine\ORM\{EntityManagerInterface, Tools\SchemaTool};
use Vizyon\Feature\Appointment\Model\StaffAbsence;
use Vizyon\Feature\Auth\Model\{User, UserGroup};
use Vizyon\Feature\Auth\Service\{SessionStore, LoginRateLimiter};
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-appointments-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php'); $container = $app->getContainer();
$session = new MemorySession(); $container->extend(SessionStore::class)->setConcrete($session);
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory . '/limits'));
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory . '/routing'));
$container->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($directory . '/cms.json'));
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$config = ['schemaVersion' => 1, 'revision' => 'appointments', 'general' => [], 'content' => ['home' => ['label' => 'Home', 'order' => 0, 'path' => '/', 'sections' => []]]];
file_put_contents($directory . '/cms.json', json_encode($config));
$url = '/api/v1/admin/appointments';
$state = static function (array $response): array { authCheck($response[0] === 200, 'Expected 200: ' . json_encode($response[1])); return $response[1]['data']; };
$fails = static function (array $response, int $status, string $message, ?string $field = null): void {
    authCheck($response[0] === $status && ($field === null || isset($response[1]['error']['fields'][$field])), $message . ' Got ' . json_encode($response));
};

[$status] = authRequest($app, 'GET', $url); authCheck($status === 401, 'The appointment area requires a session.');
[, $initial] = authRequest($app, 'GET', '/api/v1/auth/session'); $csrf = ['X-CSRF-Token' => $initial['data']['csrfToken']];
$admin = ['username' => 'termine', 'password' => 'appointment-password', 'fullName' => 'Termin Admin'];
authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
[, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf); $csrf = ['X-CSRF-Token' => $login['data']['csrfToken']];
$fails(authRequest($app, 'GET', $url), 404, 'Without the cms.json switch the area stays off.');
authCheck($state(authRequest($app, 'GET', '/api/v1/dashboard'))['appointments'] === false, 'The dashboard hides a disabled area.');
file_put_contents($directory . '/cms.json', json_encode([...$config, 'appointments' => ['enabled' => true]]));
authRequest($app, 'POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE', 'en-GB'], 'timezone' => 'Europe/Berlin', 'dateFormat' => '', 'timeFormat' => ''], $csrf);
$data = $state(authRequest($app, 'GET', $url));
authCheck($data['timezone'] === 'Europe/Berlin' && $data['defaultLocale'] === 'de-DE' && $data['types'] === [] && $data['hours']['intervals'] === [], 'An enabled area starts empty in the website time zone.');

$week = ['revision' => $data['hours']['revision'], 'intervals' => [['weekday' => 1, 'start' => '13:00', 'end' => '17:00'], ['weekday' => 1, 'start' => '09:00', 'end' => '12:00'], ['weekday' => 6, 'start' => '10:00', 'end' => '24:00']]];
authCheck(authRequest($app, 'POST', "$url/hours", $week)[0] === 403, 'Writes require CSRF.');
$fails(authRequest($app, 'POST', "$url/hours", [...$week, 'intervals' => [...$week['intervals'], ['weekday' => 1, 'start' => '11:30', 'end' => '12:30']]], $csrf), 422, 'Overlapping periods are rejected.', 'weekday.1');
$fails(authRequest($app, 'POST', "$url/hours", [...$week, 'intervals' => [['weekday' => 2, 'start' => '9:00', 'end' => '08:00']]], $csrf), 422, 'Invalid clock times are rejected.', 'intervals.0');
$data = $state(authRequest($app, 'POST', "$url/hours", $week, $csrf));
authCheck(array_column($data['hours']['intervals'], 'start') === ['09:00', '13:00', '10:00'] && $data['hours']['intervals'][2]['end'] === '24:00', 'Hours are saved sorted per weekday.');
$fails(authRequest($app, 'POST', "$url/hours", $week, $csrf), 409, 'A stale revision never overwrites newer hours.');

$fails(authRequest($app, 'POST', "$url/exceptions", ['date' => '2026-12-24', 'kind' => 'open', 'start' => null, 'end' => null, 'note' => ''], $csrf), 422, 'Extra opening needs times.', 'start');
$fails(authRequest($app, 'POST', "$url/exceptions", ['date' => '2026-02-30', 'kind' => 'closed', 'start' => null, 'end' => null, 'note' => ''], $csrf), 422, 'Impossible dates are rejected.', 'date');
$data = $state(authRequest($app, 'POST', "$url/exceptions", ['date' => '2026-12-24', 'kind' => 'closed', 'start' => null, 'end' => null, 'note' => 'Heiligabend'], $csrf));
$data = $state(authRequest($app, 'POST', "$url/exceptions", ['date' => '2026-12-19', 'kind' => 'open', 'start' => '10:00', 'end' => '14:00', 'note' => ''], $csrf));
authCheck(array_column($data['exceptions'], 'date') === ['2026-12-19', '2026-12-24'] && $data['exceptions'][1]['start'] === null, 'Exceptions are listed by date.');
$data = $state(authRequest($app, 'POST', "$url/exceptions/{$data['exceptions'][0]['id']}/delete", [], $csrf));
authCheck(count($data['exceptions']) === 1, 'Exceptions can be deleted.');

$type = ['version' => 0, 'texts' => ['de-DE' => ['name' => 'Erstgespräch', 'description' => "Kennenlernen\nund Fragen"], 'en-GB' => ['name' => '', 'description' => '']],
    'duration' => 45, 'bufferBefore' => 0, 'bufferAfter' => 15, 'slotInterval' => 15, 'leadMinutes' => 240, 'windowDays' => 60, 'location' => 'Praxis', 'active' => true, 'position' => 0];
$fails(authRequest($app, 'POST', "$url/types", [...$type, 'texts' => ['de-DE' => ['name' => '', 'description' => '']]], $csrf), 422, 'A type needs a name in the default language.', 'texts.de-DE.name');
$fails(authRequest($app, 'POST', "$url/types", [...$type, 'texts' => ['fr-FR' => ['name' => 'Rendez-vous', 'description' => '']]], $csrf), 422, 'Only active languages are accepted.', 'texts');
$fails(authRequest($app, 'POST', "$url/types", [...$type, 'duration' => 4, 'slotInterval' => 7], $csrf), 422, 'Ranges and the 5-minute grid are enforced.', 'slotInterval');
$data = $state(authRequest($app, 'POST', "$url/types", $type, $csrf)); $created = $data['types'][0];
authCheck($created['duration'] === 45 && !isset(((array) $created['texts'])['en-GB']), 'Empty translations are not stored.');
$fails(authRequest($app, 'POST', "$url/types/{$created['id']}", [...$type, 'version' => 0], $csrf), 409, 'A stale version never overwrites a type.');
$data = $state(authRequest($app, 'POST', "$url/types/{$created['id']}", [...$type, 'version' => $created['version'], 'duration' => 60], $csrf));
authCheck($data['types'][0]['duration'] === 60 && $data['types'][0]['version'] === $created['version'] + 1, 'Types are updated with a new version.');
$typeId = $created['id'];
$data = $state(authRequest($app, 'POST', "$url/types", [...$type, 'texts' => ['de-DE' => ['name' => 'Beratung', 'description' => '']], 'position' => 1], $csrf));
$secondType = $data['types'][1]['id'];

$staff = ['version' => 0, 'name' => 'Anna Berg', 'email' => 'anna@example.org', 'active' => true, 'dailyLimit' => null, 'typeIds' => [$typeId, $secondType], 'userId' => null];
$fails(authRequest($app, 'POST', "$url/staff", [...$staff, 'email' => "anna@example.org\r\nBcc: x@example.org"], $csrf), 422, 'Staff e-mails must be single addresses.', 'email');
$fails(authRequest($app, 'POST', "$url/staff", [...$staff, 'typeIds' => [999]], $csrf), 422, 'Unknown types are rejected.', 'typeIds');
$adminId = $manager->getRepository(User::class)->findOneBy(['username' => 'termine'])->getId();
$data = $state(authRequest($app, 'POST', "$url/staff", [...$staff, 'userId' => $adminId], $csrf)); $member = $data['staff'][0];
authCheck($member['user']['label'] === 'Termin Admin' && $member['typeIds'] === [$typeId, $secondType] && $data['types'][0]['staffIds'] === [$member['id']], 'Staff offers types and links an account.');
$fails(authRequest($app, 'POST', "$url/staff/{$member['id']}/absences", ['start' => '2026-12-28T00:00', 'end' => '2026-12-27T00:00', 'note' => ''], $csrf), 422, 'Absences end after they start.', 'end');
$data = $state(authRequest($app, 'POST', "$url/staff/{$member['id']}/absences", ['start' => '2099-12-28T00:00', 'end' => '2100-01-02T00:00', 'note' => 'Urlaub'], $csrf));
authCheck($data['staff'][0]['absences'][0]['start'] === '2099-12-28T00:00', 'Absences keep their local wall-clock time.');
$data = $state(authRequest($app, 'POST', "$url/types/{$secondType}/delete", ['version' => $data['types'][1]['version']], $csrf));
authCheck(count($data['types']) === 1 && $data['staff'][0]['typeIds'] === [$typeId], 'Deleting a type removes it from staff.');

foreach ([UserGroup::Editor, UserGroup::Moderator] as $group) {
    $actor = new User($group->value, 'unused', $group); $manager->persist($actor); $manager->flush();
    $session->set('user_id', $actor->getId()); $session->set('last_activity', time());
    $allowed = $group === UserGroup::Editor;
    authCheck($state(authRequest($app, 'GET', '/api/v1/dashboard'))['appointments'] === $allowed, 'The dashboard flag follows manageAppointments.');
    if (!$allowed) { $fails(authRequest($app, 'GET', $url), 403, 'Moderators cannot manage appointments.'); continue; }
    $data = $state(authRequest($app, 'GET', $url)); authCheck($data['users'] === [] && $data['linkUsers'] === false, 'Editors do not see the account list.');
    $current = $data['staff'][0];
    $fails(authRequest($app, 'POST', "$url/staff/{$current['id']}", [...$staff, 'version' => $current['version'], 'typeIds' => [$typeId], 'userId' => null], $csrf), 403, 'Editors cannot change account links.');
    $data = $state(authRequest($app, 'POST', "$url/staff/{$current['id']}", [...$staff, 'version' => $current['version'], 'typeIds' => [$typeId], 'userId' => $adminId, 'dailyLimit' => 6], $csrf));
    authCheck($data['staff'][0]['dailyLimit'] === 6 && $data['staff'][0]['user']['id'] === $adminId, 'Editors edit staff and keep the existing link.');
    $data = $state(authRequest($app, 'POST', "$url/staff/{$current['id']}/delete", ['version' => $data['staff'][0]['version']], $csrf));
    authCheck($data['staff'] === [] && $manager->getRepository(StaffAbsence::class)->count([]) === 0, 'Deleting staff removes their absences.');
}
echo "Appointments admin: switch, permissions, hours, exceptions, types, staff, absences, validation and conflicts passed.\n";
