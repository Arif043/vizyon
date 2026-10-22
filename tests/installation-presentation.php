<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Core\ApplicationFactory;
use Vizyon\Feature\Auth\Service\SessionStore;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';

$directory = sys_get_temp_dir() . '/vizyon-onboarding-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
mkdir($directory . '/config'); mkdir($directory . '/templates'); mkdir($directory . '/templates/website');
file_put_contents($directory . '/config/website.php', "<?php return ['home' => ['path' => '/', 'template' => 'website/home']];");
file_put_contents($directory . '/templates/website/home.php', '<?php echo htmlspecialchars($general["defaultTitle"], ENT_QUOTES, "UTF-8");');
putenv('DATABASE_WRITE_URL=sqlite:///' . $directory . '/database.sqlite');
putenv('DATABASE_READ_URL='); putenv('APP_BASE_PATH=/cms');
$session = new MemorySession(); $apps = [];
$create = function () use ($directory, $session, &$apps) {
    $app = authIsolateRuntime(ApplicationFactory::create($directory));
    $app->getContainer()->extend(SessionStore::class)->setConcrete($session);
    $apps[] = $app;
    return $app;
};
$admin = ['username' => 'setup-admin', 'fullName' => 'Setup Admin', 'password' => 'setup-password-long'];
$url = '/api/v1/admin/general/initialize';
try {
    $app = $create();
    [, $data] = authRequest($app, 'GET', '/api/v1/auth/session');
    authCheck(($data['data']['onboardingRequired'] ?? null) === false, 'Anonymous sessions must not query missing settings tables.');
    $csrf = ['X-CSRF-Token' => $data['data']['csrfToken']];
    [$status] = authRequest($app, 'POST', '/api/v1/auth/setup', [...$admin, 'tablePrefix' => 'setup_'], $csrf);
    authCheck($status === 201, 'Registration must provision only the chosen namespace.');
    $app = $create();
    [, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf);
    authCheck($login['data']['onboardingRequired'] === true, 'The first login must require the presentation step.');
    $csrf = ['X-CSRF-Token' => $login['data']['csrfToken']];
    [, $state] = authRequest($app, 'GET', '/api/v1/auth/session');
    authCheck($state['data']['onboardingRequired'] === true, 'An interrupted setup must resume after reload.');
    [$status, $saved] = authRequest($app, 'POST', '/api/v1/admin/general', ['defaultTitle' => 'Fresh website'], $csrf);
    authCheck($status === 200 && $saved['data']['defaultTitle'] === 'Fresh website', 'The title API must work without an initial language, never return a language-related 404.');
    $values = ['language' => 'de-DE', 'languages' => ['de-DE'], 'timezone' => 'Europe/Berlin', 'dateFormat' => 'day_month_year', 'timeFormat' => '24h'];
    [$status] = authRequest($app, 'POST', $url, $values);
    authCheck($status === 403, 'Setup completion must require CSRF.');
    foreach (['language', 'timezone', 'dateFormat', 'timeFormat'] as $field) {
        [$status, $error] = authRequest($app, 'POST', $url, [...$values, $field => ''], $csrf);
        authCheck($status === 422 && isset($error['error']['fields'][$field]), 'Every initial setting needs a specific validation error.');
    }
    [, $state] = authRequest($app, 'GET', '/api/v1/auth/session');
    authCheck($state['data']['onboardingRequired'] === true, 'Invalid setup must not mark installation complete.');
    [$status, $saved] = authRequest($app, 'POST', $url, $values, $csrf);
    authCheck($status === 200 && $saved['data']['presentation'] == $values, 'All display settings must persist together.');
    authCheck($saved['data']['defaultTitle'] === 'Fresh website', 'Onboarding must preserve existing website settings.');
    authCheck(is_file($directory . '/var/website/routing.json'), 'Setup must publish routing automatically.');
    $response = $app->handle((new \Slim\Psr7\Factory\ServerRequestFactory())->createServerRequest('GET', '/cms/'));
    authCheck($response->getStatusCode() === 200 && (string) $response->getBody() === 'Fresh website', 'The configured website must resolve without a language prefix after setup.');
    $app = $create();
    [, $state] = authRequest($app, 'GET', '/api/v1/auth/session');
    authCheck($state['data']['onboardingRequired'] === false, 'Completed installations must bypass onboarding after reload.');
    [, $state] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf);
    authCheck($state['data']['onboardingRequired'] === false, 'Subsequent logins must open the dashboard directly.');
    $csrf = ['X-CSRF-Token' => $state['data']['csrfToken']];
    $editor = [...$admin, 'username' => 'setup-editor'];
    authRequest($app, 'POST', '/api/v1/admin/users', $editor, $csrf);
    [, $state] = authRequest($app, 'POST', '/api/v1/auth/login', $editor, $csrf);
    authCheck($state['data']['onboardingRequired'] === false, 'Team members must not be sent through installation setup.');
    [$status] = authRequest($app, 'POST', $url, $values, ['X-CSRF-Token' => $state['data']['csrfToken']]);
    authCheck($status === 403, 'Editors cannot initialize global presentation.');
} finally {
    foreach ($apps as $app) $app->getContainer()->get(EntityManagerInterface::class)->getConnection()->close();
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) { if ($item->isDir()) rmdir($item->getPathname()); else unlink($item->getPathname()); }
    rmdir($directory);
}
echo "Installation presentation: registration, resume, validation, title, routing, persistence and access passed.\n";
