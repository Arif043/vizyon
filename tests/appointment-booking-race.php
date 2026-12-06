<?php

declare(strict_types=1);

use Doctrine\ORM\{EntityManagerInterface, Tools\SchemaTool};
use Vizyon\Feature\Appointment\Model\{AppointmentBooking, AppointmentStaff, AppointmentType, OpeningInterval};
use Vizyon\Feature\Appointment\Service\{BookingRateLimiter, CancelKey, BookingService};
use Vizyon\Feature\Auth\Model\SetupClaim;
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Shared\Http\ApiException;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$url = getenv('TEST_DATABASE_URL') ?: '';
authCheck(str_starts_with($url, 'mysql://'), 'Concurrency testing requires TEST_DATABASE_URL with MySQL.');
authCheck(str_ends_with(parse_url($url, PHP_URL_PATH) ?: '', '_test'), 'Use an isolated test database.');
authCheck(function_exists('pcntl_fork'), 'Concurrency testing requires pcntl.');
$directory = sys_get_temp_dir() . '/vizyon-booking-race-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
file_put_contents($directory . '/cms.json', json_encode(['schemaVersion' => 1, 'revision' => 'race', 'general' => [],
    'content' => ['home' => ['label' => 'Home', 'order' => 0, 'path' => '/', 'sections' => []]], 'appointments' => ['enabled' => true]]));
$prefix = 'race_' . bin2hex(random_bytes(4)) . '_';

/** Boots an independent application with its own connection to the shared test tables. */
function raceContainer(string $url, string $prefix, string $directory): \Psr\Container\ContainerInterface
{
    putenv('DATABASE_WRITE_URL=' . $url);
    $container = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php')->getContainer();
    $settings = $container->get('settings'); $settings['table_prefix'] = $prefix; $settings['database_read_url'] = '';
    $container->extend('settings')->setConcrete($settings);
    $container->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($directory . '/cms.json'));
    $container->extend(BookingRateLimiter::class)->setConcrete(new BookingRateLimiter($directory . '/limits-' . getmypid()));
    $container->extend(CancelKey::class)->setConcrete(new CancelKey($directory . '/secrets'));
    return $container;
}

$manager = raceContainer($url, $prefix, $directory)->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$day = (new DateTimeImmutable('tomorrow', new DateTimeZone('UTC')))->format('Y-m-d');
try {
    $manager->persist(new SetupClaim());
    for ($weekday = 1; $weekday <= 7; $weekday++) $manager->persist(new OpeningInterval($weekday, 480, 1080));
    $type = new AppointmentType(['texts' => ['de-DE' => ['name' => 'Rennen', 'description' => '']], 'duration' => 30, 'bufferBefore' => 0, 'bufferAfter' => 0,
        'slotInterval' => 30, 'leadMinutes' => 0, 'windowDays' => 30, 'position' => 0, 'location' => '', 'active' => true]);
    $manager->persist($type);
    $manager->persist(new AppointmentStaff(['name' => 'Einzige', 'email' => 'einzige@team.example', 'active' => true, 'dailyLimit' => null], [$type], null));
    $manager->flush(); $typeId = $type->id(); $manager->getConnection()->close();
    $start = microtime(true) + 1.0; $children = [];
    for ($index = 0; $index < 4; $index++) {
        $pid = pcntl_fork();
        authCheck($pid !== -1, 'Could not fork test worker.');
        if ($pid === 0) runBookingRaceWorker(raceContainer($url, $prefix, $directory), $typeId, $day, $index, $start);
        $children[] = $pid;
    }
    $statuses = [];
    foreach ($children as $pid) { pcntl_waitpid($pid, $status); authCheck(pcntl_wifexited($status), 'Booking worker failed.'); $statuses[] = pcntl_wexitstatus($status); }
    sort($statuses);
    authCheck($statuses === [0, 10, 10, 10], 'Exactly one visitor gets the only place, the others get 409: ' . json_encode($statuses));
    $manager = raceContainer($url, $prefix, $directory)->get(EntityManagerInterface::class);
    authCheck($manager->getRepository(AppointmentBooking::class)->count([]) === 1, 'Only one booking is stored.');
} finally {
    (new SchemaTool($manager))->dropSchema($manager->getMetadataFactory()->getAllMetadata());
    $manager->getConnection()->close();
}
echo "MySQL booking concurrency: one place, one booking, three conflicts passed.\n";

/** Books the same slot as the other workers at the same moment. */
function runBookingRaceWorker(\Psr\Container\ContainerInterface $container, int $typeId, string $day, int $index, float $start): never
{
    $service = $container->get(BookingService::class);
    while (microtime(true) < $start) usleep(1000);
    try {
        $service->book(['service' => $typeId, 'start' => $day . 'T10:00', 'name' => 'Gast ' . $index, 'email' => "gast{$index}@visitor.example",
            'phone' => '', 'message' => '', 'privacy' => true, 'website' => '', 'locale' => 'de-DE', 'requestId' => null], '192.0.2.' . ($index + 1));
        exit(0);
    } catch (ApiException $error) {
        exit($error->status === 409 ? 10 : 20);
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage() . PHP_EOL);
        exit(30);
    }
}
