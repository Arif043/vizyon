<?php

declare(strict_types=1);

use Vizyon\Core\ApplicationFactory;
use Doctrine\ORM\EntityManagerInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Vizyon\Feature\Auth\Service\SessionStore;
use Vizyon\Feature\Blog\Model\{BlogPost, BlogComment};
use Vizyon\Feature\Content\Service\ContentCatalog;

// Runs inside the isolated external-blog fixture, never against installation data.
$high = '/api/v1/integration';
$starts = $session->starts;
[$status, $data, $response] = $send('GET', $high . '/blogs');
authCheck($status === 401 && $session->starts === $starts && $response->getHeaderLine('Cache-Control') === 'no-store', 'Browser cookies must not authorize the high-level API or start sessions.');
[$status, $data] = $send('GET', $high . '/blogs', null, $tokens['editor']);
authCheck($status === 200 && count($data['data']['blogs']) === 2 && $data['data']['blogs'][0]['pageKey'] === 'journal'
    && !isset($data['data']['schemaHash']), 'Discovery must expose blog identifiers and fields without config tokens.');
$payload = ['pageKey' => 'journal', 'body' => 'High-level article without internal tokens'];
[$status, $created, $response] = $send('POST', $high . '/posts', $payload, $tokens['editor']);
authCheck($status === 201 && $created['data']['body'] === $payload['body'] && $created['data']['status'] === 'draft'
    && !isset($created['data']['version'], $created['data']['schemaHash']), 'Integrations create drafts with only pageKey and content.');
$highId = $created['data']['id'];
[$status, $detail] = $send('GET', $high . '/posts/' . $highId, null, $tokens['editor']);
authCheck($status === 200 && $detail['data']['pageKey'] === 'journal' && $detail['data']['locale'] === 'de-DE', 'Post IDs must resolve page and language automatically.');
[$status, $detail] = $send('GET', $high . '/posts/' . $highId, null, $tokens['moderator']);
authCheck($status === 200 && !isset($detail['data']['body']), 'Moderator read restrictions must survive the high-level adapter.');
[$status] = $send('POST', $high . '/posts', $payload, $tokens['moderator']);
authCheck($status === 403, 'High-level creation must not grant moderators post permissions.');
[$status, $listing] = $send('GET', $high . '/posts?pageKey=journal&q=high-level', null, $tokens['editor']);
authCheck($status === 200 && $listing['data']['total'] === 1 && $listing['data']['posts'][0]['id'] === $highId, 'High-level search must share the CMS scope and pagination.');
$count = $manager->getRepository(BlogPost::class)->count([]);
foreach ([['version' => 0], ['schemaHash' => 'unsafe'], ['publish' => true], ['elements' => ['unknown' => 'bad']], ['body' => '<script>bad</script>']] as $extra) {
    [$status] = $send('POST', $high . '/posts', [...$payload, ...$extra], $tokens['editor']);
    authCheck($status === 422, 'Invalid high-level fields must not bypass validation.');
}
authCheck($manager->getRepository(BlogPost::class)->count([]) === $count, 'Rejected requests must not create partial drafts.');
foreach (['?q[]=bad&pageKey=journal', '?pageKey=journal&offset=-1', '?pageKey=journal&locale[]=de-DE'] as $query) {
    [$status] = $send('GET', $high . '/posts' . $query, null, $tokens['editor']);
    authCheck($status === 422, 'Invalid query values must produce JSON validation errors.');
}
[$status] = $send('GET', $high . '/posts/' . str_repeat('0', 32), null, $tokens['editor']);
authCheck($status === 404, 'Unknown IDs must not expose another scope.');
[$status] = $send('POST', $high . '/posts/' . $highId . '/comments', ['body' => 'Draft comment'], $tokens['editor']);
authCheck($status === 404, 'The high-level API must not accept visitor comments on drafts.');

$publicationUrl = $high . '/posts/' . $highId . '/publish';
[$status] = $send('POST', $publicationUrl);
authCheck($status === 401, 'High-level publication must require a Bearer token, not a browser session.');
[$status] = $send('POST', $publicationUrl, null, $tokens['moderator']);
authCheck($status === 403, 'Moderator tokens must not publish posts.');
[$status] = $send('POST', $publicationUrl, ['version' => 1], $tokens['editor']);
authCheck($status === 422, 'Publication must reject caller-supplied internal fields.');
[$status] = $send('POST', $high . '/posts/' . str_repeat('0', 32) . '/publish', null, $tokens['editor']);
authCheck($status === 404, 'Publication must reject unknown IDs.');
[$status, $live] = $send('POST', $publicationUrl, null, $tokens['editor']);
authCheck($status === 200 && $live['data']['status'] === 'published' && $live['data']['slug'] !== ''
    && $live['data']['publishedAt'] !== null && $live['data']['pageKey'] === 'journal'
    && !isset($live['data']['version'], $live['data']['schemaHash']), 'Editors publish saved drafts by ID without internal tokens.');
[, $english] = $send('POST', $high . '/posts', [...$payload, 'locale' => 'en-GB'], $tokens['administrator']);
[$status, $live] = $send('POST', $high . '/posts/' . $english['data']['id'] . '/publish', [], $tokens['administrator']);
authCheck($status === 200 && $live['data']['locale'] === 'en-GB' && $live['data']['status'] === 'published', 'Admin publication resolves the saved locale rather than the website default.');
[, $empty] = $send('POST', $high . '/posts', ['pageKey' => 'journal', 'body' => ''], $tokens['editor']);
[$status] = $send('POST', $high . '/posts/' . $empty['data']['id'] . '/publish', null, $tokens['editor']);
authCheck($status === 422, 'Publication must enforce the normal required-content rules.');
[, $empty] = $send('GET', $high . '/posts/' . $empty['data']['id'], null, $tokens['editor']);
authCheck($empty['data']['status'] === 'draft', 'Failed publication must leave the draft unpublished.');

// Use the fixture's published post; keep moderation policy, rather than auto-approving tokens.
[, $queue] = $send('GET', $comments, null, $tokens['editor']);
$send('POST', $comments . '/settings', ['commentMode' => 'moderated', 'version' => $queue['data']['postVersion'], 'schemaHash' => $hash], $tokens['editor']);
$commentUrl = $high . '/posts/' . $post['id'] . '/comments';
$retryKey = bin2hex(random_bytes(16));
$commentBody = ['body' => 'High-level comment', 'requestId' => $retryKey];
$count = $manager->getRepository(BlogComment::class)->count([]);
[$status, $receipt] = $send('POST', $commentUrl, $commentBody, $tokens['editor']);
authCheck($status === 200 && $receipt['data']['submitted'] && !$receipt['data']['published']
    && $receipt['data']['requestId'] === $retryKey, 'Comments need only post ID and body; request IDs remain retry-safe.');
$send('POST', $commentUrl, $commentBody, $tokens['editor']);
authCheck($manager->getRepository(BlogComment::class)->count([]) === $count + 1, 'High-level retries must not create duplicate comments.');
[$status, $receipt] = $send('POST', $commentUrl, ['body' => 'Generated retry key'], $tokens['moderator']);
authCheck($status === 200 && preg_match('/\A[a-f0-9]{32}\z/', $receipt['data']['requestId']), 'A retry key is generated when omitted.');
[$status, $queue] = $send('GET', $commentUrl . '?status=pending', null, $tokens['moderator']);
authCheck($status === 200 && $queue['data']['total'] >= 2 && !isset($queue['data']['schemaHash']), 'Authorized integrations read moderation queues without editor tokens.');
$send('POST', $commentUrl, ['body' => 'Different text', 'requestId' => $retryKey], $tokens['editor']);
[$status] = $send('POST', $commentUrl, ['body' => 'Different text', 'requestId' => $retryKey], $tokens['editor']);
authCheck($status === 409, 'Conflicting retry keys must not replace an existing comment.');
[, $settings] = $send('GET', $comments, null, $tokens['editor']);
$send('POST', $comments . '/settings', ['commentMode' => 'disabled', 'version' => $settings['data']['postVersion'], 'schemaHash' => $hash], $tokens['editor']);
[$status] = $send('POST', $commentUrl, ['body' => 'Disabled comment'], $tokens['editor']);
authCheck($status === 403, 'High-level comments must honor disabled policy.');
[$status] = $send('GET', $commentUrl, null, $tokens['moderator']);
authCheck($status === 200, 'Disabling acceptance must not hide retained moderation queues.');
[, $settings] = $send('GET', $comments, null, $tokens['editor']);
$send('POST', $comments . '/settings', ['commentMode' => 'direct', 'version' => $settings['data']['postVersion'], 'schemaHash' => $hash], $tokens['editor']);
[$status, $receipt] = $send('POST', $commentUrl, ['body' => 'Direct comment'], $tokens['editor']);
authCheck($status === 200 && $receipt['data']['published'], 'High-level comments must honor direct publication policy.');

// Mounted installations must use the same token contract and post scope.
putenv('APP_BASE_PATH=/cms');
$mounted = authIsolateRuntime(ApplicationFactory::create(dirname(__DIR__, 3)));
$mounted->getContainer()->extend(EntityManagerInterface::class)->setConcrete($manager);
$mounted->getContainer()->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($directory . '/cms.json'));
$mounted->getContainer()->extend(SessionStore::class)->setConcrete($session);
$request = (new ServerRequestFactory())->createServerRequest('GET', 'https://cms.test/cms' . $high . '/posts/' . $highId)
    ->withHeader('Authorization', $tokens['editor']['Authorization']);
$response = $mounted->handle($request);
authCheck($response->getStatusCode() === 200 && $response->getHeaderLine('Cache-Control') === 'no-store', 'High-level APIs must work under APP_BASE_PATH.');
putenv('APP_BASE_PATH');
