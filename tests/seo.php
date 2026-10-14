<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Auth\Service\{LoginRateLimiter, SessionStore};
use Vizyon\Feature\General\Model\{SeoSettings, WebsiteSettings};
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-seo-test-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
putenv('DATABASE_URL=sqlite:///:memory:');
$app = require dirname(__DIR__) . '/bootstrap.php';
$container = $app->getContainer();
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory));
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());

try {
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session');
    $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    [$status] = authRequest($app, 'POST', '/api/v1/admin/general/seo', [], $csrf);
    authCheck($status === 401, 'Anonymous clients must not modify SEO.');
    $admin = ['email' => 'seo@example.com', 'password' => 'seo-password-123', 'fullName' => 'SEO Admin'];
    authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf);
    $csrf = ['X-CSRF-Token' => $login['data']['csrfToken']];
    authRequest($app, 'POST', '/api/v1/admin/general', ['defaultTitle' => 'Preserved title'], $csrf);
    $seo = ['description' => ' Eine "Website" & ihre Inhalte ', 'author' => 'Vizyon', 'robots' => 'index, follow',
        'ogSiteName' => 'Vizyon Website', 'twitterCard' => 'summary', 'twitterSite' => '@vizyon'];
    [$status] = authRequest($app, 'POST', '/api/v1/admin/general/seo', $seo);
    authCheck($status === 403, 'SEO updates must require CSRF.');
    [$status, $body] = authRequest($app, 'POST', '/api/v1/admin/general/seo', $seo, $csrf);
    authCheck($status === 200 && $body['data']['defaultTitle'] === 'Preserved title'
        && count($body['data']['headTags']) === 6, 'SEO saves must preserve website defaults and expose head tags.');
    $expected = $body['data'];
    $manager->clear();
    authCheck($manager->find(WebsiteSettings::class, 1)->toArray() === $expected, 'SEO must persist through ORM reloading.');
    foreach ([['description' => []], ['description' => null], ['description' => '<script>alert(1)</script>'],
        ['description' => str_repeat('a', 501)], ['author' => "bad\0value"], ['robots' => 'refresh'],
        ['twitterCard' => 'unsupported'], ['twitterSite' => 'https://example.com'], ['canonical' => 'https://example.com']] as $invalid) {
        [$status] = authRequest($app, 'POST', '/api/v1/admin/general/seo', $invalid, $csrf);
        authCheck($status === 422, 'Invalid metadata must fail before persistence.');
        [, $body] = authRequest($app, 'GET', '/api/v1/general');
        authCheck($body['data'] === $expected, 'Validation errors must preserve existing metadata.');
    }
    $headTags = $expected['headTags'];
    [$status, $invalid] = authRequest($app, 'POST', '/api/v1/admin/general/seo', ['titleTemplate' => str_repeat('x', 301), 'twitterSite' => 'https://example.com'], $csrf);
    authCheck($status === 422 && isset($invalid['error']['fields']['titleTemplate'], $invalid['error']['fields']['twitterSite']), 'HTTP validation must expose actionable errors for every invalid field.');
    ob_start();
    require dirname(__DIR__) . '/templates/website/seo-head.php';
    $html = ob_get_clean();
    authCheck(str_contains($html, 'property="og:site_name"') && str_contains($html, '&quot;Website&quot; &amp;'),
        'The connected head template must use property attributes and escape content.');
    authRequest($app, 'POST', '/api/v1/admin/general', ['defaultTitle' => 'Changed title'], $csrf);
    [, $body] = authRequest($app, 'GET', '/api/v1/general');
    authCheck($body['data']['seo'] === $expected['seo'], 'Regular settings saves must not erase SEO.');
    [$status, $body] = authRequest($app, 'POST', '/api/v1/admin/general/seo', [], $csrf);
    authCheck($status === 200 && $body['data']['headTags'] === [] && $body['data']['defaultTitle'] === 'Changed title',
        'Empty metadata must remove all SEO tags without changing website defaults.');
    $editor = ['email' => 'editor@example.com', 'password' => 'seo-password-123', 'fullName' => 'SEO Editor'];
    authRequest($app, 'POST', '/api/v1/admin/users', $editor, $csrf);
    [, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $editor, $csrf);
    [$status] = authRequest($app, 'POST', '/api/v1/admin/general/seo', $seo, ['X-CSRF-Token' => $login['data']['csrfToken']]);
    authCheck($status === 403, 'Editors must not modify website-wide SEO.');
} finally {
    $manager->getConnection()->close();
    foreach (glob($directory . '/*') ?: [] as $file) unlink($file);
    rmdir($directory);
}
echo "Website-wide SEO persistence, validation, access and head rendering checks passed.\n";
