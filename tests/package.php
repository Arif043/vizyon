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
$starterDirectory = getenv('VIZYON_STARTER') ?: dirname(__DIR__, 2) . '/vizyon-starter';
authCheck(is_file($starterDirectory . '/composer.json'), 'Starter checkout missing: clone Arif043/vizyon-starter next to the core or set VIZYON_STARTER.');
$starter = json_decode(file_get_contents($starterDirectory . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
$version = trim(file_get_contents(dirname(__DIR__) . '/VERSION'));
authCheck($starter['require']['vizyon/core'] === '^' . $version, 'Starter must require the current release, including its patch fixes; the website lockfile pins the installation.');
authCheck($starter['repositories'][0] === ['type' => 'vcs', 'url' => 'https://github.com/Arif043/vizyon.git'], 'Starter must use the actual private core remote, not a local path or embedded credentials.');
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
        file_put_contents($project . '/VERSION', '99.99.99');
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
            authCheck($response->getHeaderLine('Cache-Control') === 'no-store', 'CMS pages must not be cached.');
            $html = (string) $response->getBody();
            authCheck(str_contains($html, '<meta name="robots" content="noindex, nofollow">')
                && !$response->hasHeader('X-Robots-Tag'), 'Only CMS templates declare noindex; no middleware header is added.');
            authCheck(str_contains($html, $prefix . '/assets/vizyon/'), 'Installed package assets must use their dedicated namespace.');
            authCheck(str_contains($html, 'type="image/svg+xml" sizes="any" href="' . $prefix . '/assets/vizyon/images/vizyon-mark.svg"'), 'CMS favicon must resolve through the installed asset path.');
            authCheck(str_contains($html, '<img src="' . $prefix . '/assets/vizyon/images/vizyon-logo.svg"'), 'Dashboard and auth pages must use the full SVG logo.');
            authCheck(!str_contains($html, 'WEBSITE MUST NOT OVERRIDE'), 'Website templates must not shadow admin/auth views.');
            if ($path === '/admin') {
                $coreVersion = trim(file_get_contents(dirname(__DIR__) . '/VERSION'));
                authCheck(str_contains($html, '<span class="cms-version">Version ' . $coreVersion . '</span>')
                    && !str_contains($html, '99.99.99'), 'Dashboard must show the core version, never the website project version.');
            }
        }
        $container->extend(WebsiteService::class)->setConcrete(new WebsiteService($pages,
            fn (array $definitions) => new WebsiteRouter(['language' => 'de-DE', 'languages' => ['de-DE']], $definitions),
            fn () => ['defaultTitle' => $name, 'headTags' => []], $prefix));
        $response = $app->handle($factory->createServerRequest('GET', $prefix . '/'));
        authCheck($response->getStatusCode() === 200 && str_contains((string) $response->getBody(), '<title>' . $name . '</title>'), 'Render website-owned templates through installed core.');
        authCheck($response->getHeaderLine('Cache-Control') === 'public, no-cache', 'Public HTML can be cached but must revalidate so saved changes appear immediately.');
        $cached = $container->get(\Vizyon\Shared\View\PhpRenderer::class)->render(
            (new \Slim\Psr7\Response())->withHeader('Cache-Control', 'public, max-age=300'), 'website/page',
            ['locale' => 'de-DE', 'general' => ['defaultTitle' => $name], 'pageKey' => 'home', 'basePath' => $prefix,
                'websiteRouter' => new WebsiteRouter(['language' => 'de-DE', 'languages' => ['de-DE']], $pages)]);
        authCheck($cached->getHeaderLine('Cache-Control') === 'public, max-age=300', 'The renderer must preserve the website owner cache policy.');
        $template = $project . '/templates/website/page.php';
        file_put_contents($template, str_replace('declare(strict_types=1);',
            'declare(strict_types=1); $response = $response->withHeader("Cache-Control", "private, no-store");', file_get_contents($template)));
        $response = $app->handle($factory->createServerRequest('GET', $prefix . '/'));
        authCheck($response->getHeaderLine('Cache-Control') === 'private, no-store', 'The public controller must respect a website-specific cache policy.');
        mkdir($project . '/public/assets', 0755, true);
        file_put_contents($project . '/public/assets/website.css', 'website-owned');
        $publisher = new AssetPublisher();
        authCheck($publisher->publish($project) > 0, 'Publish core assets.');
        authCheck($publisher->publish($project) > 0, 'Asset publication must be repeatable.');
        authCheck(file_get_contents($project . '/public/assets/website.css') === 'website-owned', 'Do not overwrite website assets.');
        authCheck(str_contains(file_get_contents($project . '/public/assets/vizyon/.htaccess'), 'Cache-Control "no-cache"'), 'Published CMS assets must revalidate without changing website-owned cache policies.');
        authCheck(hash_file('sha256', $project . '/public/assets/vizyon/js/auth/bootstrap.js')
            === hash_file('sha256', dirname(__DIR__) . '/public/assets/js/auth/bootstrap.js'), 'Publish exact release assets.');
        authCheck(is_file($project . '/public/assets/vizyon/js/dashboard/password-change.js'), 'Installed websites need the password-change module.');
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
