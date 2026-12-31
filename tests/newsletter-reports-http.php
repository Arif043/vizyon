<?php

declare(strict_types=1);

use Vizyon\Feature\Mail\Service\{HostingerReachReports, NewsletterFailed};

/** HostingerReachReports against a local stand-in for the Reach API. */
require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';

$directory = sys_get_temp_dir() . '/vizyon-reach-reports-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
file_put_contents("$directory/router.php", <<<'PHP'
<?php
file_put_contents(__DIR__ . '/requests.log', $_SERVER['REQUEST_METHOD'] . ' ' . $_SERVER['REQUEST_URI'] . ' ' . ($_SERVER['HTTP_AUTHORIZATION'] ?? '') . "\n", FILE_APPEND);
header('Content-Type: application/json');
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH); $page = (int) ($_GET['page'] ?? 1);
if (str_starts_with($path, '/profiles/broken/')) { http_response_code(401); echo json_encode(['message' => 'Unauthenticated.']); return; }
if ($path === '/profiles/p1/automations') {
    $all = [1 => ['uuid' => 'auto-1', 'name' => 'Willkommen', 'status' => 'active', 'events' => ['started' => 12, 'in_progress' => 2, 'completed' => 9, 'failed' => 1]],
        2 => ['uuid' => 'auto-2', 'name' => 'Zweite', 'status' => 'paused']];
    echo json_encode(['data' => [$all[$page]], 'meta' => ['current_page' => $page, 'per_page' => 1, 'total' => 2]]); return;
}
if ($path === '/profiles/p1/campaigns') {
    echo json_encode(['data' => [['uuid' => 'mail-1', 'title' => 'T1', 'subject' => 'Betreff 1', 'sent_at' => '2026-12-01T08:00:00Z'], ['uuid' => 'mail-2', 'title' => 'Nur Titel', 'subject' => ''], ['uuid' => '../bad']], 'meta' => ['per_page' => 100, 'total' => 3]]); return;
}
$numbers = ['total_sent' => 10, 'delivered_count' => 9, 'bounced_count' => 1, 'opened_count' => 6, 'clicked_count' => 3, 'unsubscribed_count' => 1, 'open_rate' => 0.6];
echo json_encode(str_contains($path, 'mail-1') ? ['data' => $numbers] : $numbers);
PHP);
$port = random_int(20000, 40000);
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$directory/router.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
try {
    for ($try = 0; $try < 50 && !@fsockopen('127.0.0.1', $port); $try++) usleep(100000);
    $base = "http://127.0.0.1:$port";
    authCheck(!(new HostingerReachReports('secret', '', $base))->configured() && !(new HostingerReachReports('', 'p1', $base))->configured(), 'Token and profile are needed.');
    $reach = new HostingerReachReports('secret', 'p1', $base);
    $automations = $reach->automations();
    authCheck(count($automations) === 2 && $automations[0]->numbers === ['status' => 'active', 'started' => 12, 'inProgress' => 2, 'completed' => 9, 'failed' => 1] && $automations[1]->numbers['started'] === 0, 'All pages of automations are read.');
    $mails = $reach->mails();
    authCheck(array_map(static fn ($mail) => [$mail->id, $mail->name], $mails) === [['mail-1', 'Betreff 1'], ['mail-2', 'Nur Titel']] && $mails[0]->sentAt === '2026-12-01T08:00:00Z', 'E-mails with a usable id are read.');
    foreach ($mails as $mail) authCheck($mail->numbers === ['sent' => 10, 'delivered' => 9, 'bounced' => 1, 'opened' => 6, 'clicked' => 3, 'unsubscribed' => 1], 'Statistics with and without data wrapper.');
    $log = file_get_contents("$directory/requests.log");
    authCheck(str_contains($log, 'GET /profiles/p1/automations?page=2&per_page=100 Bearer secret') && str_contains($log, '/profiles/p1/campaigns?type=automation&page=1&per_page=100') && str_contains($log, '/profiles/p1/campaigns/mail-2/statistics'), 'Paths and parameters: ' . $log);
    foreach (["$base|broken" => 'Unauthenticated.', 'http://127.0.0.1:1|p1' => 'nicht erreichbar'] as $target => $reason) {
        [$address, $profile] = explode('|', $target);
        try { (new HostingerReachReports('secret', $profile, $address))->automations(); throw new LogicException('Must fail.'); }
        catch (NewsletterFailed $failure) { authCheck(str_contains($failure->getMessage(), $reason), $failure->getMessage()); }
    }
    echo "Newsletter reports HTTP: pages, filter, statistics and failures passed.\n";
} finally {
    proc_terminate($server); proc_close($server);
    exec('rm -rf ' . escapeshellarg($directory));
}
