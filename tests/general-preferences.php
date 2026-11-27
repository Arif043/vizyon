<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Service\{LoginRateLimiter, SessionStore};
use Vizyon\Feature\General\Model\WebsiteSettings;
use Vizyon\Feature\Media\Model\Media;
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-preferences-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php');
$container = $app->getContainer();
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory));
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory));
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$socialPath = '/api/v1/admin/general/social-profiles';
$presentationPath = '/api/v1/admin/general/presentation';

try {
    [, $general] = authRequest($app, 'GET', '/api/v1/general');
    authCheck($general['data']['socialProfiles'] === [] && !array_filter($general['data']['presentation']), 'New settings must be genuinely empty.');
    [, $options] = authRequest($app, 'GET', '/api/v1/general/presentation-options');
    authCheck(isset($options['data']['timezone']['Europe/Berlin'], $options['data']['language']['de-DE']), 'Choices must include supported languages and IANA zones.');
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session');
    $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    foreach ([$socialPath, $presentationPath] as $path) {
        [$status] = authRequest($app, 'POST', $path, [], $csrf);
        authCheck($status === 401, 'Anonymous writes must fail.');
    }
    [$status] = authRequest($app, 'GET', $socialPath);
    authCheck($status === 401, 'Hidden profiles are not readable anonymously.');
    $admin = ['username' => 'preferences', 'password' => 'preferences-password', 'fullName' => 'Preferences Admin'];
    authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf);
    $csrf = ['X-CSRF-Token' => $login['data']['csrfToken']];
    authRequest($app, 'POST', '/api/v1/admin/general', ['defaultTitle' => 'Keep title'], $csrf);
    authRequest($app, 'POST', '/api/v1/admin/general/seo', ['description' => 'Keep SEO'], $csrf);
    $favicon = new Media('image', true);
    $favicon->complete();
    $manager->persist($favicon);
    $manager->find(WebsiteSettings::class, 1)->favicon($favicon);
    $manager->flush();
    foreach ([$socialPath, $presentationPath] as $path) {
        [$status] = authRequest($app, 'POST', $path, []);
        authCheck($status === 403, 'CSRF must be required.');
    }
    $profiles = ['profiles' => [['label' => ' Instagram ', 'url' => 'https://www.instagram.com/example/'],
        ['id' => null, 'label' => 'LinkedIn', 'url' => 'https://www.linkedin.com/company/example/']]];
    [$status, $saved] = authRequest($app, 'POST', $socialPath, $profiles, $csrf);
    $rows = $saved['data']['socialProfiles'];
    authCheck($status === 200 && strlen($rows[0]['id']) === 32 && $rows[0]['label'] === 'Instagram', 'Profiles must receive stable server IDs.');
    [$status, $saved] = authRequest($app, 'POST', $socialPath, ['profiles' => array_reverse($rows)], $csrf);
    authCheck($saved['data']['socialProfiles'] === array_reverse($rows), 'Reordering must retain IDs and values.');
    authCheck($rows[0]['visible'] === true && $rows[1]['visible'] === true, 'Profiles without a visibility flag stay visible.');
    $hidden = [[...$rows[0], 'visible' => false], $rows[1]];
    [$status, $saved] = authRequest($app, 'POST', $socialPath, ['profiles' => $hidden], $csrf);
    authCheck($status === 200 && $saved['data']['socialProfiles'][0]['visible'] === false, 'Editors can hide a profile and still receive it.');
    [, $public] = authRequest($app, 'GET', '/api/v1/general');
    authCheck(array_column($public['data']['socialProfiles'], 'label') === ['LinkedIn'] && !isset($public['data']['socialProfiles'][0]['visible']),
        'The public read lists only visible profiles, in the unchanged public shape.');
    [$status, $editor] = authRequest($app, 'GET', $socialPath);
    authCheck($status === 200 && count($editor['data']['socialProfiles']) === 2, 'The editor read includes hidden profiles.');
    [$status] = authRequest($app, 'POST', $socialPath, ['profiles' => [[...$rows[0], 'visible' => 'nein']]], $csrf);
    authCheck($status === 422, 'Visibility must be a boolean.');
    [, $saved] = authRequest($app, 'POST', $socialPath, ['profiles' => $rows], $csrf);
    $presentation = ['language' => 'de-DE', 'timezone' => 'Europe/Berlin', 'dateFormat' => 'iso', 'timeFormat' => '24h', 'languages' => ['de-DE']];
    [$status, $saved] = authRequest($app, 'POST', $presentationPath, $presentation, $csrf);
    authCheck($status === 200 && $saved['data']['presentation'] === $presentation, 'Presentation must persist selected IDs.');
    $expected = $saved['data'];
    authCheck($expected['defaultTitle'] === 'Keep title' && $expected['seo']['description'] === 'Keep SEO'
        && $expected['favicon']['id'] === $favicon->id(), 'Sections must preserve title, favicon and SEO.');
    $manager->clear();
    authCheck($manager->find(WebsiteSettings::class, 1)->toArray() === $expected, 'New settings must survive ORM reloading.');
    foreach (['http://example.com', 'javascript:alert(1)', 'https://user:pass', 'https://example.com/%0aevil', '//example.com', 'not a URL'] as $url) {
        [$status, $error] = authRequest($app, 'POST', $socialPath, ['profiles' => [['label' => 'Bad', 'url' => $url]]], $csrf);
        authCheck($status === 422 && isset($error['error']['fields']['profiles.0.url']), 'Unsafe URLs need specific field errors.');
    }
    foreach ([['profiles' => [$rows[0], $rows[0]]], ['profiles' => array_fill(0, 21, ['label' => 'X', 'url' => 'https://example.com'])],
        ['profiles' => [['label' => '<script>', 'url' => 'https://example.com']]], ['profiles' => 'not a list'], ['profiles' => [], 'extra' => true]] as $invalid) {
        [$status] = authRequest($app, 'POST', $socialPath, $invalid, $csrf);
        authCheck($status === 422, 'Invalid profiles must not be accepted.');
    }
    foreach (['language' => 'unsupported', 'timezone' => '+02:00', 'dateFormat' => 'Y-m-d', 'timeFormat' => 'invalid'] as $key => $value) {
        [$status, $error] = authRequest($app, 'POST', $presentationPath, array_replace($presentation, [$key => $value]), $csrf);
        authCheck($status === 422 && isset($error['error']['fields'][$key]), 'Invalid choices need field-specific errors.');
    }
    [$status] = authRequest($app, 'POST', $presentationPath, ['language' => 'de-DE'], $csrf);
    authCheck($status === 422, 'Partial updates must not silently reset other presentation fields.');
    [, $saved] = authRequest($app, 'GET', '/api/v1/general');
    authCheck($saved['data'] === $expected, 'All failed validation must preserve saved settings.');
    [$status, $saved] = authRequest($app, 'POST', $socialPath, ['profiles' => [$rows[0]]], $csrf);
    authCheck(count($saved['data']['socialProfiles']) === 1, 'Deleting profiles must be supported.');
    [$status, $saved] = authRequest($app, 'POST', $presentationPath, [...array_fill_keys(['language', 'timezone', 'dateFormat', 'timeFormat'], ''), 'languages' => []], $csrf);
    authCheck(!array_filter($saved['data']['presentation']), 'Explicit unset choices must become null.');
    $editor = ['username' => 'editor', 'password' => 'preferences-password', 'fullName' => 'Preferences Editor'];
    authRequest($app, 'POST', '/api/v1/admin/users', $editor, $csrf);
    [, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $editor, $csrf);
    foreach ([$socialPath, $presentationPath] as $path) {
        [$status] = authRequest($app, 'POST', $path, [], ['X-CSRF-Token' => $login['data']['csrfToken']]);
        authCheck($status === 403, 'Editors cannot change fixed global settings.');
    }
    [, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, ['X-CSRF-Token' => $login['data']['csrfToken']]);
    [$status] = authRequest($app, 'POST', $socialPath, ['profiles' => [$rows[1]]], ['X-CSRF-Token' => $login['data']['csrfToken']]);
    authCheck($status === 409, 'A removed profile ID must not be reattached by a stale client.');
} finally {
    $manager->getConnection()->close();
    foreach (glob($directory . '/*') ?: [] as $file) unlink($file);
    rmdir($directory);
}
echo "General preferences persistence, validation, independent writes, access and identity checks passed.\n";
