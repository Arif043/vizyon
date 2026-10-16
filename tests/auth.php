<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Model\SetupClaim;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Auth\Service\LoginRateLimiter;
use Vizyon\Feature\Auth\Service\SessionStore;
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\ORM\Tools\SchemaValidator;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';

$url = getenv('TEST_DATABASE_URL') ?: 'sqlite:///:memory:';
if (!str_starts_with($url, 'sqlite:') && !str_ends_with(parse_url($url, PHP_URL_PATH) ?: '', '_test')) {
    throw new RuntimeException('Use a dedicated database ending in _test. Tests never reset existing users.');
}
putenv('DATABASE_WRITE_URL=' . $url);
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php');
$container = $app->getContainer();
$session = new MemorySession();
$container->extend(SessionStore::class)->setConcrete($session);
$limitDirectory = sys_get_temp_dir() . '/vizyon-auth-test-' . bin2hex(random_bytes(8));
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($limitDirectory));
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($limitDirectory));
$manager = $container->get(EntityManagerInterface::class);
$metadata = $manager->getMetadataFactory()->getAllMetadata();
authCheck((new SchemaValidator($manager))->validateMapping() === [], 'Invalid entity mappings.');
if (!$manager->getConnection()->createSchemaManager()->tablesExist(['auth_users', 'auth_setup_claim'])) {
    (new SchemaTool($manager))->createSchema($metadata);
}
authCheck($manager->getRepository(User::class)->count([]) === 0, 'Test database must contain no users.');
authCheck($manager->find(SetupClaim::class, 1) === null, 'Test database has already been initialized.');

try {
    require __DIR__ . '/Feature/Auth/scenarios.php';
} finally {
    $manager->getConnection()->close();
    foreach (glob($limitDirectory . '/*') ?: [] as $file) {
        unlink($file);
    }
    if (is_dir($limitDirectory)) {
        rmdir($limitDirectory);
    }
}
echo "Auth integration checks passed.\n";
