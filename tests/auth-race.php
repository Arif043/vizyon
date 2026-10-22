<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Model\Credentials;
use Vizyon\Feature\Auth\Model\SetupClaim;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Auth\Service\AccountService;
use Vizyon\Feature\Auth\Service\PasswordHasher;
use Vizyon\Shared\Http\ApiException;
use Vizyon\Shared\Persistence\EntityManagerFactory;
use Doctrine\ORM\Tools\SchemaTool;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$url = getenv('TEST_DATABASE_URL') ?: '';
authCheck(str_starts_with($url, 'mysql://'), 'Concurrency testing requires TEST_DATABASE_URL with MySQL.');
authCheck(str_ends_with(parse_url($url, PHP_URL_PATH) ?: '', '_test'), 'Use an isolated test database.');
authCheck(function_exists('pcntl_fork'), 'Concurrency testing requires pcntl.');
$settings = require dirname(__DIR__) . '/config/settings.php';
$settings['database_url'] = $url;
$settings['database_read_url'] = '';
$settings['auth_pepper_directory'] = sys_get_temp_dir() . '/vizyon-auth-race-' . bin2hex(random_bytes(8));
mkdir($settings['auth_pepper_directory'], 0700);
$settings['table_prefix'] = 'race_' . bin2hex(random_bytes(4)) . '_';
$manager = EntityManagerFactory::create($settings);
foreach ($manager->getConnection()->createSchemaManager()->listTableNames() as $table) {
    if (str_starts_with($table, $settings['table_prefix'])) throw new RuntimeException('Race fixture namespace collision.');
}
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
    (new SchemaTool($manager))->dropSchema($manager->getMetadataFactory()->getAllMetadata());
    $manager->getConnection()->close();
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($settings['auth_pepper_directory'], FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) { if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname()); }
    rmdir($settings['auth_pepper_directory']);
}
echo "MySQL first-admin concurrency checks passed.\n";

/** Runs one independent connection against the same first-admin setup window. */
function runSetupRaceWorker(array $settings, int $index, float $start): never
{
    $manager = EntityManagerFactory::create($settings);
    $pepper = new \Vizyon\Feature\Auth\Service\PasswordPepper($settings['auth_pepper_directory'], fn () => !$manager->getRepository(User::class)->hasPepperedPasswords());
    $accounts = new AccountService($manager, $manager->getRepository(User::class), new PasswordHasher($pepper),
        new \Vizyon\Feature\Auth\Service\InstallationSchema($manager, new \Vizyon\Shared\Persistence\PrefixStore($settings['auth_pepper_directory'] . '/database')));
    while (microtime(true) < $start) {
        usleep(1000);
    }
    try {
        $accounts->setup(Credentials::fromInput([
            'username' => 'race' . $index . '', 'password' => 'race-password-123',
            'fullName' => 'Race User ' . $index,
        ], true));
        exit(0);
    } catch (ApiException $error) {
        exit($error->status === 409 ? 10 : 20);
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage() . PHP_EOL);
        exit(30);
    }
}
