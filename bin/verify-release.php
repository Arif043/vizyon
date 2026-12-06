<?php

declare(strict_types=1);

/** Installs the archive or GitHub release and exercises setup, public saves and template accessors. */
$root = dirname(__DIR__); $version = trim(file_get_contents($root . '/VERSION'));
$github = in_array('--github', $argv ?? [], true);
$file = $root . '/var/releases/vizyon-core-' . $version . '.zip';
if (!$github && !is_file($file)) throw new RuntimeException('Run composer release:build first.');
$temporary = sys_get_temp_dir() . '/vizyon-artifact-' . bin2hex(random_bytes(8)); mkdir($temporary, 0700);
$copy = function (string $from, string $to) use (&$copy): void {
    if (is_dir($from)) {
        if (!is_dir($to)) mkdir($to, 0700, true);
        foreach (new DirectoryIterator($from) as $entry) if (!$entry->isDot() && !in_array($entry->getFilename(), ['.git', 'vendor', 'var', '.env', 'composer.lock'], true)) $copy($entry->getPathname(), $to . '/' . $entry->getFilename());
    } else copy($from, $to);
};
$run = static function (array $command, string $cwd): void {
    $environment = getenv(); unset($environment['DATABASE_WRITE_URL'], $environment['DATABASE_READ_URL'], $environment['APP_BASE_PATH']);
    $log = tmpfile(); if ($log === false) throw new RuntimeException('Cannot create installation log.');
    $process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => $log, 2 => $log], $pipes, $cwd, $environment);
    $status = proc_close($process); rewind($log); $output = stream_get_contents($log); fclose($log);
    if ($status !== 0) throw new RuntimeException($output);
};
try {
    if (!$github) {
        $zip = new ZipArchive(); if ($zip->open($file) !== true) throw new RuntimeException('Cannot inspect release archive.');
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = $zip->getNameIndex($index);
            if (str_starts_with($name, '/') || str_contains($name, '\\') || in_array('..', explode('/', $name), true)) throw new RuntimeException('Unsafe archive path.');
        }
        $zip->extractTo($temporary . '/vizyon-core'); $zip->close();
    }
    $starter = getenv('VIZYON_STARTER') ?: dirname($root) . '/vizyon-starter';
    if (!is_file($starter . '/composer.json')) throw new RuntimeException('Starter checkout missing: clone Arif043/vizyon-starter next to the core or set VIZYON_STARTER.');
    $site = $temporary . '/site'; $copy($starter, $site);
    $catalog = ['schemaVersion' => 1, 'revision' => 'release-check', 'general' => [], 'content' => [
        'check' => ['label' => 'Release check', 'path' => '/check', 'order' => 0,
            'title' => ['type' => 'text', 'label' => 'Title', 'order' => 0],
            'sections' => ['hero' => ['label' => 'Hero', 'order' => 0, 'elements' => [
                'headline' => ['type' => 'text', 'label' => 'Headline', 'order' => 0, 'required' => true],
            ]]], 'blog' => ['topic' => 'release_check', 'elements' => [
                'author' => ['type' => 'text', 'label' => 'Author', 'order' => 0],
            ]]],
    ]];
    file_put_contents($site . '/config/cms.json', json_encode($catalog, JSON_THROW_ON_ERROR));
    file_put_contents($site . '/config/website.php', "<?php\nreturn ['check' => ['path' => '/check', 'template' => 'website/release-check']];\n");
    $template = <<<'PHP'
        <?php declare(strict_types=1); ?>
        <main>
            <h1><?= $escape($content->text('hero', 'headline') ?? 'Missing') ?></h1>
            <p><?= $escape($postContent->text('author') ?? 'No author') ?></p>
            <time><?= $escape($dates->date('2026-10-09') ?? '') ?></time>
        </main>
        PHP;
    file_put_contents($site . '/templates/website/release-check.php', $template);
    if (!$github) {
        $manifest = json_decode(file_get_contents($site . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
        $manifest['repositories'] = [['type' => 'path', 'url' => '../vizyon-core', 'options' => ['symlink' => false, 'versions' => ['vizyon/core' => $version]]]];
        file_put_contents($site . '/composer.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }
    mkdir($site . '/var', 0700);
    file_put_contents($site . '/.env', 'DATABASE_WRITE_URL=sqlite:///' . $site . "/var/database.sqlite\nDATABASE_READ_URL=\nAUTH_COOKIE_SECURE=false\nAPP_BASE_PATH=\n"); chmod($site . '/.env', 0600);
    $run(['composer', 'install', '--no-dev', '--no-interaction', '--prefer-dist'], $site);
    if (trim(file_get_contents($site . '/vendor/vizyon/core/VERSION')) !== $version) throw new RuntimeException('Installed core version differs from the release under test.');
    $script = <<<'PHP'
        putenv('WEBSITE_ORIGIN=https://example.test');
        $app = require getcwd() . '/bootstrap.php';
        $send = static function ($app, $path, $body = null, $csrf = null) {
            $request = (new Slim\Psr7\Factory\ServerRequestFactory())->createServerRequest($body === null ? 'GET' : 'POST', $path)->withHeader('Content-Type', 'application/json');
            if ($csrf) $request = $request->withHeader('X-CSRF-Token', $csrf);
            if ($body !== null) $request->getBody()->write(json_encode($body));
            $response = $app->handle($request);
            return [$response->getStatusCode(), json_decode((string) $response->getBody(), true)];
        };
        [$status, $session] = $send($app, '/api/v1/auth/session');
        if ($status !== 200 || !$session['data']['registration']['setupAvailable']) throw new RuntimeException('Archive first-admin form failed.');
        $credentials = ['username' => 'artifact-admin', 'fullName' => 'Archive Admin', 'password' => 'artifact-test-password'];
        [$status, $setup] = $send($app, '/api/v1/auth/setup', [...$credentials, 'tablePrefix' => 'artifact_'], $session['data']['csrfToken']);
        if ($status !== 201) throw new RuntimeException('Archive migration/setup failed: HTTP ' . $status . ', ' . ($setup['error']['code'] ?? 'unknown'));
        $app = require getcwd() . '/bootstrap.php';
        [$status, $login] = $send($app, '/api/v1/auth/login', $credentials, $session['data']['csrfToken']);
        if ($status !== 200 || !$login['data']['user']['admin']) throw new RuntimeException('Installed archive login failed.');
        if (!$login['data']['onboardingRequired']) throw new RuntimeException('Installed archive must require initial display settings.');
        $presentation = ['language' => 'de-DE', 'languages' => ['de-DE'], 'timezone' => 'Europe/Berlin', 'dateFormat' => 'day_month_year', 'timeFormat' => '24h'];
        [$status] = $send($app, '/api/v1/admin/general/initialize', $presentation, $login['data']['csrfToken']);
        if ($status !== 200) throw new RuntimeException('Installed archive display setup failed.');
        [$status, $session] = $send($app, '/api/v1/auth/session');
        if ($status !== 200 || $session['data']['onboardingRequired']) throw new RuntimeException('Installed archive setup did not complete.');
        if (!is_file(getcwd() . '/var/website/routing.json')) throw new RuntimeException('Installed archive routing missing.');
        $dashboard = $app->handle((new Slim\Psr7\Factory\ServerRequestFactory())->createServerRequest('GET', '/admin'));
        $installedVersion = trim(file_get_contents(getcwd() . '/vendor/vizyon/core/VERSION'));
        if ($dashboard->getStatusCode() !== 200 || !str_contains((string) $dashboard->getBody(), '<span class="cms-version">Version ' . $installedVersion . '</span>')) {
            throw new RuntimeException('Installed dashboard version display failed.');
        }
        if ($dashboard->hasHeader('Permissions-Policy') || !str_contains($dashboard->getHeaderLine('Content-Security-Policy'), "worker-src 'self' blob:")) {
            throw new RuntimeException('Installed dashboard did not retain the Core security policy.');
        }
        foreach (['vendor/quill/quill.js', 'vendor/jimp/editor-worker.js', 'js/dashboard/page-publication.js', 'js/dashboard/password-change.js'] as $asset) {
            if (!is_file(getcwd() . '/public/assets/vizyon/' . $asset)) throw new RuntimeException('Installed editor assets missing.');
        }
        $csrf = $session['data']['csrfToken']; $url = '/api/v1/admin/content/check';
        [$status, $page] = $send($app, $url);
        if ($status !== 200) throw new RuntimeException('Installed content catalog failed.');
        $tokens = ['schemaHash' => $page['data']['schemaHash'], 'version' => $page['data']['values']['version']];
        [$status, $page] = $send($app, $url, [...$tokens, 'title' => 'Direct save', 'seo' => []], $csrf);
        if ($status !== 200) throw new RuntimeException('Installed metadata save failed.');
        $tokens['version'] = $page['data']['values']['version'];
        [$status] = $send($app, $url . '/sections/hero', [...$tokens, 'elements' => ['headline' => 'Visible immediately']], $csrf);
        if ($status !== 200) throw new RuntimeException('Installed section save failed.');
        [$status, $blog] = $send($app, '/api/v1/posts?pageKey=check');
        if ($status !== 200) throw new RuntimeException('Installed blog catalog failed.');
        [$status, $savedPost] = $send($app, '/api/v1/posts?pageKey=check', ['body' => 'Public on save', 'elements' => ['author' => 'Artifact author']], $csrf);
        if ($status !== 201 || ($savedPost['data']['post']['status'] ?? null) !== 'published') {
            throw new RuntimeException('Installed shared blog API did not publish the new post.');
        }
        $container = Vizyon\Core\ApplicationFactory::container(getcwd());
        $reader = $container->get(Vizyon\Api\CmsReader::class);
        $public = $reader->page('check', 'de-DE'); $posts = $reader->posts('check', 'de-DE');
        if (($public['title'] ?? null) !== 'Direct save' || ($public['sections']['hero']['headline'] ?? null) !== 'Visible immediately'
            || count($posts) !== 1 || $posts[0]['body'] !== 'Public on save') throw new RuntimeException('Installed saves are not immediately public.');
        $content = Vizyon\Api\Content::fromPage($public);
        $postContent = Vizyon\Api\Content::fromElements($posts[0]);
        if ($content->text('hero', 'headline') !== 'Visible immediately' || $content->container('hero')?->text('headline') !== 'Visible immediately'
            || $postContent->text('author') !== 'Artifact author' || Vizyon\Api\Content::fromPage(null)->images('missing') !== []) {
            throw new RuntimeException('Installed convenience API failed.');
        }
        $connection = $container->get(Doctrine\ORM\EntityManagerInterface::class)->getConnection();
        if ($connection->isConnectedToPrimary()) throw new RuntimeException('Installed public reads used the write connection.');
        $connection->close();
        foreach (['/check' => 'No author', '/check/' . $posts[0]['slug'] => 'Artifact author'] as $path => $author) {
            $response = $app->handle((new Slim\Psr7\Factory\ServerRequestFactory())->createServerRequest('GET', $path));
            $html = (string) $response->getBody();
            if ($response->getStatusCode() !== 200 || !str_contains($html, '<h1>Visible immediately</h1>') || !str_contains($html, '<p>' . $author . '</p>')) {
                throw new RuntimeException('Installed website template convenience views failed.');
            }
            if (!str_contains($html, '<time>09.10.2026</time>') || !str_contains($response->getHeaderLine('Permissions-Policy'), 'camera=()')) {
                throw new RuntimeException('Installed website date formatting or starter security policy failed.');
            }
        }
        $sitemap = $app->handle((new Slim\Psr7\Factory\ServerRequestFactory())->createServerRequest('GET', '/sitemap.xml'));
        if ($sitemap->getStatusCode() !== 200 || !str_contains((string) $sitemap->getBody(), '<loc>https://example.test/check</loc>')) {
            throw new RuntimeException('Installed website sitemap did not include the indexable page.');
        }
        [$status, $changed] = $send($app, '/api/v1/admin/account/password',
            ['currentPassword' => $credentials['password'], 'password' => 'artifact-rotated-password'], $csrf);
        $rotated = $changed['data']['csrfToken'] ?? null;
        if ($status !== 200 || !($changed['data']['changed'] ?? false) || !$rotated || $rotated === $csrf) {
            throw new RuntimeException('Installed password change or CSRF rotation failed.');
        }
        [$status, $logout] = $send($app, '/api/v1/auth/logout', [], $rotated);
        if ($status !== 200) throw new RuntimeException('Installed password-change session was not retained.');
        [$status] = $send($app, '/api/v1/auth/login', [...$credentials, 'password' => 'artifact-rotated-password'], $logout['data']['csrfToken']);
        if ($status !== 200) throw new RuntimeException('Installed changed password cannot sign in.');
        PHP;
    $run([PHP_BINARY, '-r', $script], $site);
    $source = $github ? 'private GitHub release with unchanged starter manifest' : 'archive with a local test repository (GitHub access not tested)';
    fwrite(STDOUT, "Starter installed {$source}: version, setup, routing, assets, public saves, read-only reads, template views, security headers, sitemap and password change/login passed.\n");
} finally {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temporary, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $entry) { if ($entry->isDir() && !$entry->isLink()) rmdir($entry->getPathname()); else unlink($entry->getPathname()); } rmdir($temporary);
}
