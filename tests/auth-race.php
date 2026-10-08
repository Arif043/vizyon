<?php

declare(strict_types=1);

use App\Feature\Auth\Model\Credentials;
use App\Feature\Auth\Model\SetupClaim;
use App\Feature\Auth\Model\User;
use App\Feature\Auth\Service\AccountService;
use App\Feature\Auth\Service\PasswordHasher;
use App\Shared\Http\ApiException;
use App\Shared\Persistence\EntityManagerFactory;
use Doctrine\ORM\Tools\SchemaTool;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$url = getenv('TEST_DATABASE_URL') ?: '';
authCheck(str_starts_with($url, 'mysql://'), 'Concurrency testing requires TEST_DATABASE_URL with MySQL.');
authCheck(str_ends_with(parse_url($url, PHP_URL_PATH) ?: '', '_test'), 'Use an isolated test database.');
authCheck(function_exists('pcntl_fork'), 'Concurrency testing requires pcntl.');
$settings = require dirname(__DIR__) . '/config/settings.php';
$settings['database_url'] = $url;
$settings['setup_token'] = str_repeat('r', 32);
$manager = EntityManagerFactory::create($settings);
$database = 'vizyon_auth_race_' . bin2hex(random_bytes(6)) . '_test';
$manager->getConnection()->createSchemaManager()->createDatabase($database);
$manager->getConnection()->close();
$settings['database_url'] = str_replace(parse_url($url, PHP_URL_PATH), '/' . $database, $url);
$manager = EntityManagerFactory::create($settings);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$manager->getConnection()->close();
$start = microtime(true) + 0.5;
$children = [];
for ($index = 0; $index < 2; $index++) {
    $pid = pcntl_fork();
    authCheck($pid !== -1, 'Could not fork test worker.');
    if ($pid === 0) {
        runSetupRaceWorker($settings, $index, $start);
    }
    $children[] = $pid;
}
$statuses = [];
try {
    foreach ($children as $pid) {
        pcntl_waitpid($pid, $status);
        authCheck(pcntl_wifexited($status), 'Setup worker failed.');
        $statuses[] = pcntl_wexitstatus($status);
    }
    sort($statuses);
    authCheck($statuses === [0, 10], 'Exactly one setup must succeed and the other must return 409.');
    $manager = EntityManagerFactory::create($settings);
    authCheck($manager->getRepository(User::class)->count([]) === 1, 'Race must persist only one user.');
    authCheck($manager->getRepository(User::class)->findOneBy([])->isAdmin(), 'Race winner must be admin.');
    authCheck($manager->find(SetupClaim::class, 1) !== null, 'Race winner must claim setup.');
} finally {
    $manager->getConnection()->createSchemaManager()->dropDatabase($database);
    $manager->getConnection()->close();
}
echo "MySQL first-admin concurrency checks passed.\n";

/** Runs one independent connection against the same first-admin setup window. */
function runSetupRaceWorker(array $settings, int $index, float $start): never
{
    $manager = EntityManagerFactory::create($settings);
    $accounts = new AccountService($manager, $manager->getRepository(User::class), new PasswordHasher(), $settings);
    while (microtime(true) < $start) {
        usleep(1000);
    }
    try {
        $accounts->setup(Credentials::fromInput([
            'email' => 'race' . $index . '@example.com', 'password' => 'race-password-123',
        ], true), $settings['setup_token']);
        exit(0);
    } catch (ApiException $error) {
        exit($error->status === 409 ? 10 : 20);
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage() . PHP_EOL);
        exit(30);
    }
}
