<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Model\SetupClaim;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Auth\Model\UserGroup;
use Vizyon\Feature\Auth\Service\LoginRateLimiter;
use Vizyon\Feature\Auth\Service\SessionStore;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php');
$container = $app->getContainer();
$session = new MemorySession();
$container->extend(SessionStore::class)->setConcrete($session);
$limitDirectory = sys_get_temp_dir() . '/vizyon-groups-test-' . bin2hex(random_bytes(8));
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($limitDirectory));
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$password = 'group-test-password-123';
$admin = new User('admin', password_hash($password, PASSWORD_DEFAULT), UserGroup::Administrator);
$editor = new User('editor', password_hash($password, PASSWORD_DEFAULT));
$manager->persist($admin);
$manager->persist($editor);
$manager->persist(new SetupClaim());
$manager->flush();
try {
    require __DIR__ . '/Feature/Auth/group-scenarios.php';
} finally {
    $manager->getConnection()->close();
    foreach (glob($limitDirectory . '/*') ?: [] as $file) unlink($file);
    if (is_dir($limitDirectory)) rmdir($limitDirectory);
}
foreach (UserGroup::options() as $option) {
    authCheck(strlen($option['description']) > 20, "Group {$option['value']} explains its abilities.");
}
authCheck(str_contains(UserGroup::Moderator->description(), 'Kommentare') && !UserGroup::Moderator->permissions()['managePosts'],
    'The moderator help matches the permission matrix.');
authCheck(str_contains(UserGroup::Editor->description(), 'Kein Zugriff auf Seiten') && !UserGroup::Editor->permissions()['manageWebsite'],
    'The editor help matches the permission matrix.');
authCheck(UserGroup::Administrator->permissions()['manageAppointments'] && UserGroup::Editor->permissions()['manageAppointments']
    && !UserGroup::Moderator->permissions()['manageAppointments'] && str_contains(UserGroup::Editor->description(), 'Termine')
    && !str_contains(UserGroup::Moderator->description(), 'Termine'), 'Administrators and editors manage appointments, moderators do not.');
echo "User group integration checks passed.\n";
