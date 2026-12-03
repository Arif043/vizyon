<?php

declare(strict_types=1);

use Vizyon\Core\ApplicationFactory;
use Doctrine\ORM\EntityManagerInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Vizyon\Feature\Auth\Service\SessionStore;
use Vizyon\Feature\Blog\Model\{BlogPost, BlogComment};
use Vizyon\Feature\Content\Service\ContentCatalog;

// Runs inside the isolated external-blog fixture, never against installation data.
$posts = '/api/v1/posts';
$journal = $posts . '?pageKey=journal';
[$status, $cookieCatalog] = $send('GET', '/api/v1/blogs');
authCheck($status === 200, 'The same blog catalog must accept a browser session.');
foreach (['/api/v1/integration/blogs', '/api/v1/admin/content/journal/blog'] as $removedRoute) {
    [$status] = $send('GET', $removedRoute);
    authCheck($status === 404, 'Retired routes must not expose duplicate blog contracts.');
}
[$status, $data] = $send('GET', '/api/v1/blogs', null, $tokens['editor']);
authCheck($status === 200 && count($data['data']['blogs']) === 2 && $data['data']['blogs'][0]['pageKey'] === 'journal'
    && !isset($data['data']['schemaHash']), 'Discovery must expose blog identifiers and fields without config tokens.');
$payload = ['body' => 'Shared API article without internal tokens'];
[$status, $created, $response] = $send('POST', $journal, $payload, $tokens['editor']);
authCheck($status === 201 && $created['data']['post']['body'] === $payload['body'] && $created['data']['post']['status'] === 'published'
    && isset($created['data']['post']['version'], $created['data']['schemaHash']), 'Integration-created posts become visible immediately.');
$highId = $created['data']['post']['id'];
[$status, $detail] = $send('GET', $posts . '/' . $highId, null, $tokens['editor']);
authCheck($status === 200 && $detail['data']['key'] === 'journal' && $detail['data']['locale'] === 'de-DE', 'Post IDs must resolve page and language automatically.');
[$status, $cookieDetail] = $send('GET', $posts . '/' . $highId);
authCheck($status === 200 && $cookieDetail['data'] === $detail['data'], 'The response document must match for authorized cookie and token clients.');
[$status, $detail] = $send('GET', $posts . '/' . $highId, null, $tokens['moderator']);
authCheck($status === 200 && !isset($detail['data']['post']['body']), 'Moderator read restrictions must survive the shared contract.');
[$status] = $send('POST', $journal, $payload, $tokens['moderator']);
authCheck($status === 403, 'Shared API creation must not grant moderators post permissions.');
[$status, $listing] = $send('GET', $posts . '?pageKey=journal&q=shared%20api', null, $tokens['editor']);
authCheck($status === 200 && $listing['data']['total'] === 1 && $listing['data']['posts'][0]['id'] === $highId, 'Shared API search must share the CMS scope and pagination.');
$count = $manager->getRepository(BlogPost::class)->count([]);
foreach ([['version' => 0], ['schemaHash' => 'unsafe'], ['publish' => true], ['elements' => ['unknown' => 'bad']], ['body' => '<script>bad</script>']] as $extra) {
    [$status] = $send('POST', $journal, [...$payload, ...$extra], $tokens['editor']);
    authCheck($status === 422, 'Invalid high-level fields must not bypass validation.');
}
authCheck($manager->getRepository(BlogPost::class)->count([]) === $count, 'Rejected requests must not create partial drafts.');
foreach (['?q[]=bad&pageKey=journal', '?pageKey=journal&offset=-1', '?pageKey=journal&locale[]=de-DE'] as $query) {
    [$status] = $send('GET', $posts . $query, null, $tokens['editor']);
    authCheck($status === 422, 'Invalid query values must produce JSON validation errors.');
}
[$status] = $send('GET', $posts . '/' . str_repeat('0', 32), null, $tokens['editor']);
authCheck($status === 404, 'Unknown IDs must not expose another scope.');
[$status] = $send('POST', $posts . '/' . $highId . '/comments', ['body' => 'Draft comment'], $tokens['editor']);
authCheck($status === 200, 'Saved posts accept comments according to the CMS policy immediately.');

$publicationUrl = $posts . '/' . $highId . '/publish';
[$status] = $send('POST', $publicationUrl);
authCheck($status === 403, 'Cookie-authenticated publication must still require CSRF.');
[$status] = $send('POST', $publicationUrl, null, $tokens['moderator']);
authCheck($status === 403, 'Moderator tokens must not publish posts.');
[$status] = $send('POST', $publicationUrl, ['version' => 1], $tokens['editor']);
authCheck($status === 422, 'Publication must reject partial concurrency tokens.');
[$status] = $send('POST', $posts . '/' . str_repeat('0', 32) . '/publish', null, $tokens['editor']);
authCheck($status === 404, 'Publication must reject unknown IDs.');
[$status, $live] = $send('POST', $publicationUrl, null, $tokens['editor']);
authCheck($status === 200 && $live['data']['post']['status'] === 'published' && $live['data']['post']['slug'] !== ''
    && $live['data']['post']['publishedAt'] !== null && $live['data']['key'] === 'journal'
    && isset($live['data']['post']['version'], $live['data']['schemaHash']), 'Editors publish saved drafts by ID without internal tokens.');
[, $english] = $send('POST', $journal . '&locale=en-GB', $payload, $tokens['administrator']);
[$status, $live] = $send('POST', $posts . '/' . $english['data']['post']['id'] . '/publish', [], $tokens['administrator']);
authCheck($status === 200 && $live['data']['locale'] === 'en-GB' && $live['data']['post']['status'] === 'published', 'Admin publication resolves the saved locale rather than the website default.');
$before = $manager->getRepository(BlogPost::class)->count([]);
[$status] = $send('POST', $journal, ['body' => ''], $tokens['editor']);
authCheck($status === 422, 'Saving must enforce required-content rules.');
authCheck($manager->getRepository(BlogPost::class)->count([]) === $before, 'Invalid content must not create partial posts.');

// Use the fixture's published post; keep moderation policy, rather than auto-approving tokens.
[, $queue] = $send('GET', $comments, null, $tokens['editor']);
$send('POST', $comments . '/settings', ['commentMode' => 'moderated', 'version' => $queue['data']['postVersion'], 'schemaHash' => $hash], $tokens['editor']);
$commentUrl = $posts . '/' . $post['id'] . '/comments';
$retryKey = bin2hex(random_bytes(16));
$commentBody = ['body' => 'Shared API comment', 'requestId' => $retryKey];
$count = $manager->getRepository(BlogComment::class)->count([]);
[$status, $receipt] = $send('POST', $commentUrl, $commentBody, $tokens['editor']);
authCheck($status === 200 && $receipt['data']['submitted'] && !$receipt['data']['published']
    && $receipt['data']['requestId'] === $retryKey, 'Comments need only post ID and body; request IDs remain retry-safe.');
$send('POST', $commentUrl, $commentBody, $tokens['editor']);
authCheck($manager->getRepository(BlogComment::class)->count([]) === $count + 1, 'Shared API retries must not create duplicate comments.');
[$status, $receipt] = $send('POST', $commentUrl, ['body' => 'Generated retry key'], $tokens['moderator']);
authCheck($status === 200 && preg_match('/\A[a-f0-9]{32}\z/', $receipt['data']['requestId']), 'A retry key is generated when omitted.');
[$status, $queue] = $send('GET', $commentUrl . '?status=pending', null, $tokens['moderator']);
authCheck($status === 200 && $queue['data']['total'] >= 2 && isset($queue['data']['schemaHash']), 'Bearer and cookie clients receive one versioned moderation format.');
$send('POST', $commentUrl, ['body' => 'Different text', 'requestId' => $retryKey], $tokens['editor']);
[$status] = $send('POST', $commentUrl, ['body' => 'Different text', 'requestId' => $retryKey], $tokens['editor']);
authCheck($status === 409, 'Conflicting retry keys must not replace an existing comment.');
[, $settings] = $send('GET', $comments, null, $tokens['editor']);
$send('POST', $comments . '/settings', ['commentMode' => 'disabled', 'version' => $settings['data']['postVersion'], 'schemaHash' => $hash], $tokens['editor']);
[$status] = $send('POST', $commentUrl, ['body' => 'Disabled comment'], $tokens['editor']);
authCheck($status === 403, 'Shared API comments must honor disabled policy.');
[$status] = $send('GET', $commentUrl, null, $tokens['moderator']);
authCheck($status === 200, 'Disabling acceptance must not hide retained moderation queues.');
[, $settings] = $send('GET', $comments, null, $tokens['editor']);
$send('POST', $comments . '/settings', ['commentMode' => 'direct', 'version' => $settings['data']['postVersion'], 'schemaHash' => $hash], $tokens['editor']);
[$status, $receipt] = $send('POST', $commentUrl, ['body' => 'Direct comment'], $tokens['editor']);
authCheck($status === 200 && $receipt['data']['published'], 'Shared API comments must honor direct publication policy.');

// Mounted installations must use the same token contract and post scope.
putenv('APP_BASE_PATH=/cms');
$mounted = authIsolateRuntime(ApplicationFactory::create(dirname(__DIR__, 3)));
$mounted->getContainer()->extend(EntityManagerInterface::class)->setConcrete($manager);
$mounted->getContainer()->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($directory . '/cms.json'));
$mounted->getContainer()->extend(SessionStore::class)->setConcrete($session);
$request = (new ServerRequestFactory())->createServerRequest('GET', 'https://cms.test/cms' . $posts . '/' . $highId)
    ->withHeader('Authorization', $tokens['editor']['Authorization']);
$response = $mounted->handle($request);
authCheck($response->getStatusCode() === 200 && $response->getHeaderLine('Cache-Control') === 'no-store', 'Shared API APIs must work under APP_BASE_PATH.');
putenv('APP_BASE_PATH');
