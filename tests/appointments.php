<?php

declare(strict_types=1);

use Doctrine\ORM\{EntityManagerInterface, Tools\SchemaTool};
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
authCheck($data['timezone'] === 'Europe/Berlin' && $data['defaultLocale'] === 'de-DE' && $data['types'] === [] && $data['slots'] === [] && $data['closures'] === [], 'An enabled area starts empty in the website time zone.');

$type = ['version' => 0, 'texts' => ['de-DE' => ['name' => 'Erstgespräch', 'description' => "Kennenlernen\nund Fragen"], 'en-GB' => ['name' => '', 'description' => '']],
    'duration' => 45, 'leadMinutes' => 240, 'windowDays' => 60, 'location' => 'Praxis', 'active' => true, 'position' => 0];
authCheck(authRequest($app, 'POST', "$url/types", $type)[0] === 403, 'Writes require CSRF.');
$fails(authRequest($app, 'POST', "$url/types", [...$type, 'texts' => ['de-DE' => ['name' => '', 'description' => '']]], $csrf), 422, 'A type needs a name in the default language.', 'texts.de-DE.name');
$fails(authRequest($app, 'POST', "$url/types", [...$type, 'texts' => ['fr-FR' => ['name' => 'Rendez-vous', 'description' => '']]], $csrf), 422, 'Only active languages are accepted.', 'texts');
$fails(authRequest($app, 'POST', "$url/types", [...$type, 'duration' => 4], $csrf), 422, 'Ranges are enforced.', 'duration');
$fails(authRequest($app, 'POST', "$url/types", [...$type, 'slotInterval' => 15], $csrf), 422, 'The raster no longer exists.');
$data = $state(authRequest($app, 'POST', "$url/types", $type, $csrf)); $created = $data['types'][0];
authCheck($created['duration'] === 45 && !isset(((array) $created['texts'])['en-GB']) && !isset($created['bufferBefore']), 'Empty translations are not stored.');
$fails(authRequest($app, 'POST', "$url/types/{$created['id']}", [...$type, 'version' => 0], $csrf), 409, 'A stale version never overwrites a type.');
$data = $state(authRequest($app, 'POST', "$url/types/{$created['id']}", [...$type, 'version' => $created['version'], 'duration' => 60], $csrf));
authCheck($data['types'][0]['duration'] === 60 && $data['types'][0]['version'] === $created['version'] + 1, 'Types are updated with a new version.');
$typeId = $created['id'];
$data = $state(authRequest($app, 'POST', "$url/types", [...$type, 'texts' => ['de-DE' => ['name' => 'Beratung', 'description' => '']], 'duration' => 30, 'position' => 1], $csrf));
$secondType = $data['types'][1];

$fails(authRequest($app, 'POST', "$url/slots", ['weekday' => 8, 'start' => '9:00', 'typeId' => $typeId], $csrf), 422, 'Weekday and clock time are validated.', 'start');
$fails(authRequest($app, 'POST', "$url/slots", ['weekday' => 1, 'start' => '09:00', 'typeId' => 999], $csrf), 422, 'Unknown types are rejected.', 'typeId');
$data = $state(authRequest($app, 'POST', "$url/slots", ['weekday' => 1, 'start' => '10:00', 'typeId' => $secondType['id']], $csrf));
$data = $state(authRequest($app, 'POST', "$url/slots", ['weekday' => 1, 'start' => '09:00', 'typeId' => $typeId], $csrf));
authCheck(array_column($data['slots'], 'start') === ['09:00', '10:00'] && $data['slots'][0]['typeId'] === $typeId, 'Slots are listed by weekday and time.');
$fails(authRequest($app, 'POST', "$url/slots", ['weekday' => 1, 'start' => '10:15', 'typeId' => $typeId], $csrf), 422, 'Overlapping slots of one day are rejected.');
$fails(authRequest($app, 'POST', "$url/slots", ['weekday' => 7, 'start' => '23:30', 'typeId' => $typeId], $csrf), 422, 'Slots end on their own day.');
$fails(authRequest($app, 'POST', "$url/slots", ['weekday' => 1, 'start' => '09:00', 'typeId' => $typeId], $csrf), 422, 'The same slot exists only once.');
$fails(authRequest($app, 'POST', "$url/types/{$typeId}", [...$type, 'version' => $data['types'][0]['version'], 'duration' => 90], $csrf), 422, 'A longer duration must not make slots overlap.');
$data = $state(authRequest($app, 'POST', "$url/slots", ['weekday' => 3, 'start' => '14:00', 'typeId' => $typeId], $csrf));
$monday = $data['slots'][0]['id']; $wednesday = $data['slots'][2]['id'];

$fails(authRequest($app, 'POST', "$url/closures", ['date' => '2099-02-30', 'slotId' => null, 'note' => ''], $csrf), 422, 'Impossible dates are rejected.', 'date');
$fails(authRequest($app, 'POST', "$url/closures", ['date' => '2099-12-21', 'slotId' => $wednesday, 'note' => ''], $csrf), 422, 'A blocked slot must lie on the chosen weekday.', 'slotId');
$data = $state(authRequest($app, 'POST', "$url/closures", ['date' => '2099-12-23', 'slotId' => $wednesday, 'note' => 'Fortbildung'], $csrf));
$data = $state(authRequest($app, 'POST', "$url/closures", ['date' => '2099-12-21', 'slotId' => null, 'note' => 'Urlaub'], $csrf));
authCheck(array_column($data['closures'], 'date') === ['2099-12-21', '2099-12-23'] && $data['closures'][1]['slotId'] === $wednesday, 'Blocked dates are listed by date.');
$fails(authRequest($app, 'POST', "$url/closures", ['date' => '2099-12-21', 'slotId' => $monday, 'note' => ''], $csrf), 422, 'A blocked day is not blocked twice.', 'date');
$data = $state(authRequest($app, 'POST', "$url/closures/{$data['closures'][0]['id']}/delete", [], $csrf));
authCheck(count($data['closures']) === 1, 'Blocked dates can be released.');
$data = $state(authRequest($app, 'POST', "$url/slots/{$wednesday}/delete", [], $csrf));
authCheck(count($data['slots']) === 2 && $data['closures'] === [], 'Deleting a slot removes its blocked dates.');
$data = $state(authRequest($app, 'POST', "$url/types/{$secondType['id']}/delete", ['version' => $data['types'][1]['version']], $csrf));
authCheck(count($data['types']) === 1 && array_column($data['slots'], 'typeId') === [$typeId], 'Deleting a type removes its slots.');

foreach ([UserGroup::Editor, UserGroup::Moderator] as $group) {
    $actor = new User($group->value, 'unused', $group); $manager->persist($actor); $manager->flush();
    $session->set('user_id', $actor->getId()); $session->set('last_activity', time());
    $allowed = $group === UserGroup::Editor;
    authCheck($state(authRequest($app, 'GET', '/api/v1/dashboard'))['appointments'] === $allowed, 'The dashboard flag follows manageAppointments.');
    if (!$allowed) { $fails(authRequest($app, 'GET', $url), 403, 'Moderators cannot manage appointments.'); continue; }
    $data = $state(authRequest($app, 'POST', "$url/slots", ['weekday' => 2, 'start' => '08:00', 'typeId' => $typeId], $csrf));
    authCheck(count($data['slots']) === 2 && $data['slots'][1]['weekday'] === 2, 'Editors edit the weekly plan.');
}
echo "Appointments admin: switch, permissions, types, weekly slots, overlaps, blocked dates, validation and conflicts passed.\n";
