<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use Slim\Psr7\{UploadedFile, Factory\ServerRequestFactory};
use Vizyon\Feature\Media\Model\Media;
use Vizyon\Feature\Media\Service\MediaStorage;
use Vizyon\Shared\View\PhpRenderer;

/** Images and videos in funnel templates: upload, keep, replace, remove, shared references, cleanup and failures. */
require __DIR__ . '/Feature/Funnel/setup.php';

$directory = sys_get_temp_dir() . '/vizyon-funnel-media-' . bin2hex(random_bytes(8)); mkdir($directory, 0700); mkdir("$directory/templates/website", 0700, true);
file_put_contents("$directory/templates/website/page.php", 'page');
$sent = []; $app = funnelApp($directory, $sent); $container = $app->getContainer();
$image = static fn (string $label, int $order): array => ['type' => 'image', 'label' => $label, 'order' => $order];
$elements = ['heading' => ['type' => 'text', 'label' => 'Titel', 'order' => 0], 'cover' => $image('Titelbild', 1), 'video' => ['type' => 'video', 'label' => 'Video', 'order' => 2],
    'box' => ['type' => 'container', 'label' => 'Box', 'order' => 3, 'elements' => ['photos' => ['type' => 'image_series', 'label' => 'Fotos', 'order' => 0]]]];
file_put_contents("$directory/cms.json", json_encode(['schemaVersion' => 1, 'revision' => 'media', 'general' => (object) [], 'content' => (object) [],
    'funnelTemplates' => ['landing' => ['label' => 'Landingpage', 'for' => ['optin'], 'elements' => $elements]]]));
mkdir("$directory/templates/website/funnel");
file_put_contents("$directory/templates/website/funnel/landing.php", '<?php echo json_encode(["values" => $page["values"], "media" => $page["media"]]);');
$settings = $container->get('settings'); $settings['website_templates'] = "$directory/templates"; $container->extend('settings')->setConcrete($settings);
$container->extend('website.pages')->setConcrete(['home' => ['path' => '/', 'template' => 'website/page']]);
$container->extend(PhpRenderer::class)->setConcrete(new PhpRenderer(dirname(__DIR__) . '/templates', "$directory/templates"));
$png = static function (string $name = 'a.png') use ($directory): UploadedFile {
    $file = "$directory/" . bin2hex(random_bytes(4)) . $name; imagepng(imagecreatetruecolor(40, 30), $file);
    return new UploadedFile($file, 'photo.png', 'image/png', filesize($file));
};
$broken = static function () use ($directory): UploadedFile {
    $file = "$directory/broken" . bin2hex(random_bytes(4)); file_put_contents($file, 'invalid');
    return new UploadedFile($file, 'x.png', 'image/png', 7);
};
$mp4 = static function () use ($directory, $container): UploadedFile {
    $file = "$directory/clip.mp4"; $ffmpeg = $container->get('settings')['ffmpeg_binary'];
    $process = proc_open([$ffmpeg, '-nostdin', '-loglevel', 'error', '-f', 'lavfi', '-i', 'testsrc2=size=64x64:rate=12', '-t', '1', '-c:v', 'libx264', $file], [], $pipes);
    authCheck(proc_close($process) === 0, 'Could not generate video fixture.');
    return new UploadedFile($file, 'clip.mp4', 'video/mp4', filesize($file));
};
$url = '/api/v1/admin/funnels';
$data = static function (array $response, int $status = 200): array { authCheck($response[0] === $status, "Expected $status: " . json_encode($response[1])); return $response[1]['data']; };
try {
    $csrf = funnelAdmin($app);
    $draft = ['version' => 0, 'title' => 'Checkliste', 'description' => '', 'locale' => 'de-DE', 'requiresEmail' => true, 'published' => true, 'consentText' => 'Hinweis.', 'newsletterText' => 'Ja.'];
    $id = $data(funnelUpload($app, '/api/v1/admin/funnels/settings', $draft, $csrf, ['a.pdf', samplePdf()]))['funnels'][0]['id'];
    $current = funnelEntry($app, $id); $standard = array_column($current['nodes'], null, 'id')['optin']['settings']['hooks'][0];
    foreach ($current['nodes'] as &$node) if ($node['id'] === 'optin') $node['settings']['hooks'] = [$standard, ['name' => 'Zwei']];
    unset($node);
    $data(authRequest($app, 'POST', "$url/$id", ['version' => $current['version'], 'nodes' => $current['nodes'], 'edges' => $current['edges']], $csrf));
    $funnel = static fn (): array => funnelEntry($app, $id);
    [$one, $two] = array_column(array_column($funnel()['nodes'], null, 'id')['optin']['settings']['hooks'], 'id');
    $page = static fn (): array => array_column($funnel()['pages'], null, 'role')['optin'];
    $save = static function (array $values, array $variants = [], array $files = [], ?int $version = null) use ($app, $url, $csrf, $funnel, $id): array {
        $body = ['version' => $version ?? $funnel()['version'], 'template' => 'landing', 'values' => $values, 'variants' => $variants];
        if ($files === []) return authRequest($app, 'POST', "$url/$id/pages/optin", $body, $csrf);
        $request = (new ServerRequestFactory())->createServerRequest('POST', "$url/$id/pages/optin")->withParsedBody(['payload' => json_encode($body)])
            ->withUploadedFiles($files)->withHeader('X-CSRF-Token', $csrf['X-CSRF-Token']);
        $response = $app->handle($request);
        return [$response->getStatusCode(), json_decode((string) $response->getBody(), true)];
    };
    $storage = $container->get(MediaStorage::class);
    $stored = static fn (): array => array_map(static fn (Media $media): string => $media->id(), $container->get(EntityManagerInterface::class)->getRepository(Media::class)->findAll());
    $files = static fn (): int => count(glob(dirname($storage->path(str_repeat('0', 32), 'webp')) . '/*') ?: []);
    $exists = static fn (string $media, string $extension = 'webp'): bool => is_file($storage->path($media, $extension));
    $web = static function (string $query) use ($app): array {
        parse_str($query, $params);
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/de/checkliste?' . $query)->withQueryParams($params);
        return json_decode((string) $app->handle($request)->getBody(), true);
    };

    // Upload an image, a video and a series inside a container; the second hook shows the same.
    $box = ['id' => 'box1', 'elements' => ['photos' => [['id' => 'p1', 'upload' => 'f2', 'alt' => 'Serie']]]];
    $data($save(['heading' => 'Erste', 'cover' => ['upload' => 'f0', 'alt' => 'Titel'], 'video' => ['upload' => 'f1'], 'box' => $box], [], ['f0' => $png(), 'f1' => $mp4(), 'f2' => $png()]));
    authCheck(count($funnel()['media']) === 3 && count($stored()) === 3, 'Three media are stored and owned by the funnel.');
    $content = $page()['values']; $cover = $content['cover']['mediaId']; $video = $content['video']['mediaId']; $photo = $content['box']['elements']['photos'][0]['mediaId'];
    authCheck($exists($cover) && $exists($video, 'mp4') && $exists($photo) && $content['cover']['alt'] === 'Titel', 'Optimized files exist.');
    $shown = $web("h=$two");
    authCheck($shown['values']['cover']['mediaId'] === $cover, 'A hook without deviation shows the page media.');
    $urls = array_column($shown['media'], 'url', 'id');
    authCheck(count($urls) === 3 && $urls[$cover] === "/media/$cover/file", 'The website gets media like blog posts do.');

    // A JSON save keeps stored media; foreign ids, missing alt text, broken, unassigned and stale uploads change nothing.
    $data($save($content));
    $before = [$stored(), $files(), $funnel()['version']];
    $refused = static function (array $response, string $field, int $status = 422) use ($stored, $files, $funnel, $before): void {
        authCheck($response[0] === $status && ($field === '' || isset($response[1]['error']['fields'][$field])), 'Refused with field: ' . json_encode($response[1]));
        authCheck([$stored(), $files(), $funnel()['version']] === $before, 'Old data and media stay, nothing new is kept.');
    };
    $with = static function (array $over) use (&$content): array { return [...$content, ...$over]; };
    $refused($save($with(['cover' => ['mediaId' => str_repeat('a', 32), 'alt' => 'x']])), 'values.cover');
    $refused($save($with(['cover' => ['upload' => 'f0', 'alt' => '']]), [], ['f0' => $png()]), 'values.cover.alt');
    $refused($save($with(['cover' => ['upload' => 'f0', 'alt' => 'x']]), [$two => ['cover' => ['upload' => 'f1', 'alt' => 'y']]], ['f0' => $png(), 'f1' => $broken()]), "variants.$two.cover");
    $refused($save($content, [], ['f0' => $png()]), 'elements');
    $refused($save($with(['cover' => ['upload' => 'f0', 'alt' => 'x']]), [], ['f0' => $png()], $before[2] - 1), '', 409);

    // Replacing frees the old file; a deviation may share a medium, which then survives.
    $data($save($with(['cover' => ['upload' => 'f0', 'alt' => 'Neu']]), [], ['f0' => $png()]));
    $content = $page()['values']; $new = $content['cover']['mediaId'];
    authCheck($new !== $cover && !$exists($cover) && $exists($new) && count($stored()) === 3, 'The replaced image is deleted.');
    $data($save($content, [$two => ['cover' => ['mediaId' => $new, 'alt' => 'Geteilt']]]));
    $data($save($with(['cover' => null]), $page()['variants']));
    authCheck($exists($new), 'A shared medium stays while a deviation uses it.');

    // Removing a hook, a value and the whole funnel frees what nothing uses anymore.
    $current = $funnel();
    foreach ($current['nodes'] as &$node) if ($node['id'] === 'optin') $node['settings']['hooks'] = [$node['settings']['hooks'][0]];
    unset($node);
    $data(authRequest($app, 'POST', "$url/$id", ['version' => $current['version'], 'nodes' => $current['nodes'], 'edges' => $current['edges']], $csrf));
    authCheck(!$exists($new) && $exists($video, 'mp4') && count($stored()) === 2, 'A removed hook frees its images.');
    $content = $page()['values'];
    $data($save($with(['box' => ['id' => $content['box']['id'], 'elements' => ['photos' => []]]])));
    authCheck(!$exists($photo) && count($stored()) === 1, 'An emptied series frees its images.');
    $version = $data(authRequest($app, 'GET', '/api/v1/admin/funnels/settings'))['funnels'][0]['version'];
    $data(authRequest($app, 'POST', "/api/v1/admin/funnels/settings/$id/delete", ['version' => $version], $csrf));
    authCheck(!$exists($video, 'mp4') && $stored() === [], 'Deleting the funnel frees all media.');
} finally {
    $remove = static function (string $path) use (&$remove): void {
        if (!is_dir($path)) { @unlink($path); return; }
        foreach (array_diff(scandir($path), ['.', '..']) as $name) $remove("$path/$name");
        rmdir($path);
    };
    $remove($directory);
}
echo "Funnel page media: upload, refused saves, replacement, shared references and cleanup passed.\n";
