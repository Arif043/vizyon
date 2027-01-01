<?php

declare(strict_types=1);

use Vizyon\Feature\Mail\Service\{HostingerReach, NewsletterFailed};

/** HostingerReach against a local stand-in for the Reach API: tags are created once by name and sent as UUIDs with the contact. */
require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';

$directory = sys_get_temp_dir() . '/vizyon-reach-http-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
file_put_contents("$directory/router.php", <<<'PHP'
<?php
$log = __DIR__ . '/requests.log';
$body = json_decode(file_get_contents('php://input'), true);
file_put_contents($log, json_encode([$_SERVER['REQUEST_URI'], $body, $_SERVER['HTTP_AUTHORIZATION'] ?? '']) . "\n", FILE_APPEND);
header('Content-Type: application/json');
if (str_ends_with($_SERVER['REQUEST_URI'], '/tags')) {
    // Shaped like Reach's real answer (2026-12-15): a plain list, the tag's name in `value`.
    echo json_encode(array_map(static fn (string $name) => ['uuid' => 'uuid-' . strtolower(str_replace(' ', '-', $name)), 'type' => 'custom', 'value' => $name, 'created_at' => '2026-12-10T06:43:24Z'], $body['names']));
    return;
}
if (($body['email'] ?? '') === 'refused@example.org') { http_response_code(422); echo json_encode(['message' => 'The email is invalid.']); return; }
echo json_encode(['data' => ['uuid' => 'contact']]);
PHP);
$port = random_int(20000, 40000);
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$directory/router.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
$requests = static function () use ($directory): array {
    $lines = is_file("$directory/requests.log") ? file("$directory/requests.log", FILE_IGNORE_NEW_LINES) : [];
    return array_map(static fn (string $line) => json_decode($line, true), $lines);
};
try {
    for ($try = 0; $try < 50 && !@fsockopen('127.0.0.1', $port); $try++) usleep(100000);
    $base = "http://127.0.0.1:$port";
    $reach = new HostingerReach('secret', 'profile-1', ['global-tag'], $base);
    authCheck($reach->configured() && $reach->tagsAvailable(), 'Token and profile make tags available.');
    $reach->subscribe('anna@example.org', 'Download: Ratgeber', ['Thema KI', 'Ratgeber']);
    [$tags, $contact] = $requests();
    authCheck($tags[0] === '/profiles/profile-1/tags' && $tags[1] === ['names' => ['Thema KI', 'Ratgeber']] && $tags[2] === 'Bearer secret', 'Tags are created or found by name in the profile.');
    authCheck($contact[0] === '/profiles/profile-1/contacts' && $contact[1]['tag_uuids'] === ['global-tag', 'uuid-thema-ki', 'uuid-ratgeber'], 'The contact carries the global and the resolved tags.');
    $reach->subscribe('ben@example.org', 'Download: Ratgeber', ['thema ki']);
    $all = $requests();
    authCheck(count($all) === 3 && $all[2][1]['tag_uuids'] === ['global-tag', 'uuid-thema-ki'], 'Known tags are not requested again, also in other spelling.');
    try { $reach->subscribe('refused@example.org', 'Download: Ratgeber'); throw new LogicException('Refused address must fail.'); }
    catch (NewsletterFailed $failure) { authCheck($failure->contact && str_contains($failure->getMessage(), 'The email is invalid.'), 'A refused address fails for this contact only.'); }
    $plain = new HostingerReach('secret', '', [], $base);
    authCheck(!$plain->tagsAvailable(), 'Without a profile there are no tags per download.');
    $plain->subscribe('cleo@example.org', 'Download: Ratgeber');
    $last = $requests(); $last = end($last);
    authCheck($last[0] === '/contacts' && !isset($last[1]['tag_uuids']), 'Without tags the contact goes to the default profile as before.');
    try { $plain->subscribe('dora@example.org', 'Download: Ratgeber', ['Thema KI']); throw new LogicException('Tags without profile must fail.'); }
    catch (NewsletterFailed $failure) { authCheck(!$failure->contact && str_contains($failure->getMessage(), 'REACH_PROFILE_UUID'), 'Tags without a profile pause the transfer with a clear reason.'); }
    try { (new HostingerReach('secret', 'p', [], 'http://127.0.0.1:1'))->subscribe('eve@example.org', 'x', ['A']); throw new LogicException('Unreachable must fail.'); }
    catch (NewsletterFailed $failure) { authCheck(!$failure->contact && str_contains($failure->getMessage(), 'nicht erreichbar'), 'An unreachable Reach pauses the transfer.'); }
    echo "Download Reach HTTP: tags by name, cache, refusals, default profile and pause reasons passed.\n";
} finally {
    proc_terminate($server); proc_close($server);
    exec('rm -rf ' . escapeshellarg($directory));
}
