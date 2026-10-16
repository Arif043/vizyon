<?php

declare(strict_types=1);

use Vizyon\Core\{ApplicationFactory, AssetPublisher};
use Vizyon\Feature\Localization\Service\WebsiteRouter;
use Vizyon\Feature\Website\Service\WebsiteService;
use Slim\Psr7\Factory\ServerRequestFactory;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$root = sys_get_temp_dir() . '/vizyon-package-test-' . bin2hex(random_bytes(8));
mkdir($root, 0700);
$manifest = json_decode(file_get_contents(dirname(__DIR__) . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
authCheck($manifest['name'] === 'vizyon/core' && $manifest['type'] === 'library', 'Core must be a Composer library.');
authCheck($manifest['license'] === 'proprietary' && isset($manifest['autoload']['psr-4']['Vizyon\\']), 'Private core needs an independent namespace.');
authCheck(isset($manifest['autoload']['psr-4']['App\\Migrations\\']), 'Existing Doctrine migration identities must remain intact.');
$prefix = getenv('APP_BASE_PATH') ?: '';
$pages = ['home' => ['path' => '/', 'template' => 'website/page']];
$factory = new ServerRequestFactory();
try {
    try { (new AssetPublisher())->publish(ApplicationFactory::directory()); throw new RuntimeException('Recursive core publication accepted.'); }
    catch (RuntimeException $error) { authCheck(str_contains($error->getMessage(), 'separate website project'), 'Reject recursive publication into the source directory.'); }
    foreach (['one', 'two'] as $name) {
        $project = $root . '/' . $name;
        mkdir($project . '/config', 0700, true);
        $project = realpath($project);
        mkdir($project . '/templates/website', 0700, true);
        mkdir($project . '/templates/auth', 0700, true);
        file_put_contents($project . '/composer.json', '{}');
        file_put_contents($project . '/config/website.php', '<?php return ' . var_export($pages, true) . ';');
        file_put_contents($project . '/templates/auth/access.php', 'WEBSITE MUST NOT OVERRIDE CORE AUTH');
        copy(__DIR__ . '/fixtures/website/page.php', $project . '/templates/website/page.php');
        $app = authIsolateRuntime(ApplicationFactory::create($project));
        $container = $app->getContainer();
        $settings = $container->get('settings');
        authCheck($settings['media_directory'] === $project . '/var/media', 'Default media storage must belong to the website.');
        authCheck($settings['auth_limits_directory'] === $project . '/var/auth-limits', 'Rate limits must not share core storage.');
        authCheck($container->get('website.pages') === $pages, 'Use the consuming project page registry.');
        foreach (['/admin', '/admin/login', '/admin/register'] as $path) {
            $response = $app->handle($factory->createServerRequest('GET', $prefix . $path));
            authCheck($response->getStatusCode() === 200, 'Installed core shells must render without a database.');
            $html = (string) $response->getBody();
            authCheck(str_contains($html, $prefix . '/assets/vizyon/'), 'Installed package assets must use their dedicated namespace.');
            authCheck(str_contains($html, 'type="image/svg+xml" sizes="any" href="' . $prefix . '/assets/vizyon/images/vizyon-mark.svg"'), 'CMS favicon must resolve through the installed asset path.');
            authCheck(str_contains($html, '<img src="' . $prefix . '/assets/vizyon/images/vizyon-mark.svg"'), 'Dashboard and auth branding must use the shared SVG mark.');
            authCheck(!str_contains($html, 'WEBSITE MUST NOT OVERRIDE'), 'Website templates must not shadow admin/auth views.');
        }
        $container->extend(WebsiteService::class)->setConcrete(new WebsiteService($pages,
            fn (array $definitions) => new WebsiteRouter(['language' => 'de-DE', 'languages' => ['de-DE']], $definitions),
            fn () => ['defaultTitle' => $name, 'headTags' => []], $prefix));
        $response = $app->handle($factory->createServerRequest('GET', $prefix . '/'));
        authCheck($response->getStatusCode() === 200 && str_contains((string) $response->getBody(), '<title>' . $name . '</title>'), 'Render website-owned templates through installed core.');
        mkdir($project . '/public/assets', 0755, true);
        file_put_contents($project . '/public/assets/website.css', 'website-owned');
        $publisher = new AssetPublisher();
        authCheck($publisher->publish($project) > 0, 'Publish core assets.');
        authCheck($publisher->publish($project) > 0, 'Asset publication must be repeatable.');
        authCheck(file_get_contents($project . '/public/assets/website.css') === 'website-owned', 'Do not overwrite website assets.');
        authCheck(hash_file('sha256', $project . '/public/assets/vizyon/js/auth/bootstrap.js')
            === hash_file('sha256', dirname(__DIR__) . '/public/assets/js/auth/bootstrap.js'), 'Publish exact release assets.');
    }
    $linked = $root . '/linked';
    mkdir($linked);
    file_put_contents($linked . '/composer.json', '{}');
    symlink($root . '/one/public', $linked . '/public');
    try { (new AssetPublisher())->publish($linked); throw new RuntimeException('Symlink destination accepted.'); }
    catch (RuntimeException $error) { authCheck(str_contains($error->getMessage(), 'symlinks'), 'Reject symlinks before copying assets.'); }
} finally {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        if ($file->isDir() && !$file->isLink()) rmdir($file->getPathname());
        else unlink($file->getPathname());
    }
    rmdir($root);
}
echo "Private library bootstrap, project isolation, template ownership and asset publication checks passed.\n";
