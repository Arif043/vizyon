<?php

declare(strict_types=1);

use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Core\ApplicationFactory;
use Vizyon\Shared\Persistence\{MigrationFactory, EntityManagerFactory, PrefixStore, TablePrefix};
use Vizyon\Feature\Auth\Service\{PasswordPepper, PasswordHasher, SessionStore};
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Content\Model\PageDraft;
use Vizyon\Feature\Media\Model\Media;
use Vizyon\Feature\General\Model\{WebsiteSettings, PresentationSettings};

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
$root = sys_get_temp_dir() . '/vizyon-release-restore-' . bin2hex(random_bytes(8));
$project = $root . '/original'; mkdir($project . '/config', 0700, true);
$copy = function (string $from, string $to) use (&$copy): void {
    if (is_dir($from)) { if (!is_dir($to)) mkdir($to, 0700, true); foreach (new DirectoryIterator($from) as $entry) if (!$entry->isDot()) $copy($entry->getPathname(), $to . '/' . $entry->getFilename()); }
    else { copy($from, $to); chmod($to, 0600); }
};
$db = $project . '/db.sqlite';
putenv('DATABASE_WRITE_URL=sqlite:///' . $db); putenv('DATABASE_READ_URL'); putenv('APP_BASE_PATH=');
file_put_contents($project . '/.env', 'DATABASE_WRITE_URL=sqlite:///' . $db . "\nAUTH_COOKIE_SECURE=false\n");
file_put_contents($project . '/config/cms.json', json_encode(['schemaVersion' => 1, 'revision' => 'restore', 'general' => [], 'content' => ['home' => ['label' => 'Home', 'order' => 0, 'path' => '/', 'sections' => []]]]));
(new PrefixStore($project . '/var/database'))->write(new TablePrefix('restore_'), 'ready');
$settings = ApplicationFactory::container($project)->get('settings'); $manager = EntityManagerFactory::create($settings); $connection = $manager->getConnection();
try {
    $migrations = MigrationFactory::create($manager); $migrations->getMetadataStorage()->ensureInitialized();
    $target = $migrations->getVersionAliasResolver()->resolveVersionAlias('App\\Migrations\\Version20261030090000');
    $migrations->getMigrator()->migrate($migrations->getMigrationPlanCalculator()->getPlanUntilVersion($target), new MigratorConfiguration());
    $hasher = new PasswordHasher(new PasswordPepper($project . '/var/secrets', static fn () => true));
    $hash = $hasher->hash('restore-password-123');
    // Historical fixture data predates the new ORM columns; DBAL is required to seed that old schema.
    $connection->insert('restore_auth_users', ['username' => 'restore-admin', 'fullName' => 'Restore Admin', 'passwordHash' => $hash, 'userGroup' => 'administrator', 'active' => 1]);
    $connection->insert('restore_auth_setup_claim', ['id' => 1]);
    $connection->close(); $copy($project, $root . '/before-upgrade');
    MigrationFactory::migrate($manager); $manager->clear();
    $user = $manager->getRepository(User::class)->findByUsername('restore-admin');
    authCheck($user->credentialVersion() === 1 && $hasher->verify('restore-password-123', $user->getPasswordHash()), 'Upgrade must preserve administrator credentials.');
    $page = new PageDraft('home', 'de-DE'); $page->replace('Restored title', []); $page->publish([]); $manager->persist($page);
    $general = new WebsiteSettings(); $general->setPresentation(PresentationSettings::fromInput(['language' => 'de-DE', 'languages' => ['de-DE'], 'timezone' => '', 'dateFormat' => '', 'timeFormat' => ''])); $manager->persist($general);
    $media = new Media('image'); $media->complete(); $manager->persist($media); $manager->flush();
    mkdir($project . '/var/media', 0700); $image = imagecreatetruecolor(8, 8); imagewebp($image, $project . '/var/media/' . $media->id() . '.webp');
    MigrationFactory::migrate($manager); $connection->close();
    $copy($project, $root . '/backup'); $copy($root . '/backup', $root . '/restored');
    $restored = $root . '/restored'; putenv('DATABASE_WRITE_URL=sqlite:///' . $restored . '/db.sqlite');
    $app = ApplicationFactory::create($restored); $app->getContainer()->extend(SessionStore::class)->setConcrete(new MemorySession());
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session');
    [$status] = authRequest($app, 'POST', '/api/v1/auth/login', ['username' => 'restore-admin', 'password' => 'restore-password-123'], ['X-CSRF-Token' => $session['data']['csrfToken']]);
    authCheck($status === 200, 'Restored database and pepper must allow login.');
    authCheck($app->getContainer()->get(\Vizyon\Api\CmsReader::class)->page('home', 'de-DE')['title'] === 'Restored title', 'Restore must retain published page snapshots.');
    authCheck(hash_file('sha256', $restored . '/var/media/' . $media->id() . '.webp') === hash_file('sha256', $project . '/var/media/' . $media->id() . '.webp'), 'Restore must retain the complete media file.');
    authCheck(PrefixStore::configured($restored) === 'restore_' && fileperms($restored . '/var/secrets/password-pepper') % 512 === 0600, 'Restored namespace and private secret permissions must remain intact.');
    $app->getContainer()->get(EntityManagerInterface::class)->getConnection()->close();
    // A rollback uses the complete pre-upgrade backup, not a destructive down migration.
    $copy($root . '/before-upgrade', $root . '/rollback');
    $rollback = EntityManagerFactory::create([...$settings, 'database_url' => 'sqlite:///' . $root . '/rollback/db.sqlite']);
    $tables = $rollback->getConnection()->createSchemaManager();
    authCheck(!isset($tables->listTableColumns('restore_cms_page_drafts')['publication']), 'Rollback backup must preserve the original pre-upgrade schema.');
    $rollback->getConnection()->close();
} finally {
    $connection->close();
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $entry) { if ($entry->isDir()) rmdir($entry->getPathname()); else unlink($entry->getPathname()); } rmdir($root);
}
echo "Release upgrade, repeated migration, full database/media/pepper/prefix restore and pre-upgrade rollback backup passed.\n";
