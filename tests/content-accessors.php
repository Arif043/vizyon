<?php

declare(strict_types=1);

use Vizyon\Api\Content;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';

$media = [
    ['id' => 'desktop', 'kind' => 'image', 'status' => 'ready', 'url' => '/site/media/desktop/file'],
    ['id' => 'mobile', 'kind' => 'image', 'status' => 'ready', 'url' => '/site/media/mobile/file'],
    ['id' => 'movie', 'kind' => 'video', 'status' => 'ready', 'url' => '/site/media/movie/file'],
    ['id' => 'movie_mobile', 'kind' => 'video', 'status' => 'ready', 'url' => '/site/media/movie_mobile/file'],
    ['id' => 'queued', 'kind' => 'image', 'status' => 'queued', 'url' => '/must-not-appear'],
];
$image = ['mediaId' => 'desktop', 'alt' => ' Garden ', 'mobile' => ['mediaId' => 'mobile', 'alt' => ' Close-up ']];
$general = ['elements' => ['contact' => ['id' => 'contact-id', 'elements' => [
    'phone' => ' 123 ', 'count' => 0, 'link' => ['url' => 'mailto:hello@example.test'], 'logo' => $image,
]]], 'media' => $media];
$values = ['hero' => [
    'headline' => ' Hello ', 'empty' => '  ', 'zero' => 0, 'decimal' => 1.5, 'numericText' => '12',
    'date' => '2028-02-29', 'badDate' => '2026-02-29', 'wrong' => ['not' => 'text'],
    'image' => $image, 'decorative' => ['mediaId' => 'desktop', 'alt' => ''],
    'movie' => ['mediaId' => 'movie', 'mobile' => ['mediaId' => 'movie_mobile']],
    'missing' => ['mediaId' => 'foreign'], 'queued' => ['mediaId' => 'queued'],
    'gallery' => [$image, ['mediaId' => 'foreign'], null, ['mediaId' => 'mobile', 'alt' => ' Second ']],
    'link' => ['url' => ' /contact ', 'label' => 'Contact'],
    'nested' => ['id' => 'nested-id', 'elements' => ['title' => 'Nested', 'image' => $image]],
    'items' => [
        ['id' => 'second', 'elements' => ['name' => 'Second', 'details' => ['id' => 'details', 'elements' => ['text' => 'Deep']]]],
        ['id' => 'first', 'elements' => ['name' => 'First']],
    ],
]];
$content = new Content($values, $media, $general);
authCheck($content->text('hero', 'headline') === 'Hello', 'Text must trim and resolve section keys.');
foreach (['empty', 'zero', 'wrong', 'absent'] as $key) authCheck($content->text('hero', $key) === null, 'Wrong or empty text must be null.');
authCheck($content->number('hero', 'zero') === 0 && $content->number('hero', 'decimal') === 1.5, 'Numbers must preserve zero and their native type.');
authCheck($content->number('hero', 'numericText') === null && (new Content(['n' => INF]))->number('n') === null, 'Numbers must not coerce strings or expose nonfinite floats.');
authCheck($content->date('hero', 'date') === '2028-02-29' && $content->date('hero', 'badDate') === null, 'Date helper must reject impossible dates.');
authCheck($content->link('hero', 'link') === '/contact' && $content->link('hero', 'headline') === null, 'Link helper returns only a filled URL from link values.');
$picture = $content->image('hero', 'image');
authCheck($picture === ['src' => '/site/media/desktop/file', 'alt' => 'Garden', 'mobile' => ['src' => '/site/media/mobile/file', 'alt' => 'Close-up']], 'Image and mobile must resolve document-owned URLs and alt text.');
authCheck($content->image('hero', 'decorative')['alt'] === '', 'Decorative images must retain an empty alt.');
foreach (['missing', 'queued', 'movie'] as $key) authCheck($content->image('hero', $key) === null, 'Missing, nonready or wrong-kind images must not resolve.');
authCheck($content->video('hero', 'movie') === ['src' => '/site/media/movie/file', 'mobile' => ['src' => '/site/media/movie_mobile/file']], 'Videos must resolve both variants.');
authCheck($content->video('hero', 'image') === null, 'Images must not be treated as videos.');
$images = $content->images('hero', 'gallery');
authCheck(count($images) === 2 && $images[0] === $picture && $images[1]['alt'] === 'Second', 'Galleries must preserve order and skip unresolved items.');
authCheck($content->images('hero', 'image') === [] && $content->images('missing') === [], 'Only image-series lists yield galleries.');
authCheck($content->text('hero', 'nested', 'title') === 'Nested', 'Paths must unwrap single container elements.');
$nested = $content->container('hero', 'nested');
authCheck($nested?->id() === 'nested-id' && $nested->text('title') === 'Nested' && $nested->image('image') === $picture, 'Container scopes must retain identity and media.');
$items = $content->containers('hero', 'items');
authCheck(array_map(fn (Content $item) => $item->id(), $items) === ['second', 'first'], 'Repeated containers must preserve saved order.');
authCheck($items[0]->text('details', 'text') === 'Deep' && $items[1]->text('name') === 'First', 'Repeated scopes must support nesting.');
authCheck($content->container('hero', 'items') === null && $content->containers('hero', 'headline') === [], 'Wrong container shapes must not be coerced.');
authCheck($content->container('hero')?->text('headline') === 'Hello' && $content->text('hero', 'headline') === 'Hello', 'Section scoping must not mutate its parent.');
authCheck((new Content(['section' => ['id' => 'Editable ID', 'title' => 'Title']]))->container('section')?->text('id') === 'Editable ID', 'An ordinary element named id must not turn a section into a container instance.');
authCheck($content->generalText('contact', 'phone') === '123' && $content->generalText('contact', 'count') === '0', 'General compatibility helper preserves numeric zero.');
authCheck($content->generalLink('contact', 'link') === 'mailto:hello@example.test', 'General links must use the general document.');
authCheck($content->general()->image('contact', 'logo') === $picture, 'General scope must resolve its own media list.');
$indexed = array_column($media, null, 'id');
authCheck((new Content($values, $indexed))->image('hero', 'image') === $picture, 'Indexed page media and general/post media lists must both work.');
authCheck(Content::fromPage(['sections' => $values, 'media' => $indexed], $general)->generalText('contact', 'phone') === '123', 'Page factory must retain optional general content.');
authCheck(Content::fromElements(['elements' => ['image' => $image], 'media' => $media])->image('image') === $picture, 'General/blog factories must unwrap document elements.');
$empty = Content::fromPage(null);
authCheck($empty->text('missing') === null && $empty->image('missing') === null && $empty->containers('missing') === [], 'Absent pages must provide safe empty accessors.');
$foreign = new Content(['image' => $image], [], $general);
authCheck($foreign->image('image') === null && $foreign->general()->image('contact', 'logo') === $picture, 'Page media must not borrow general media with matching IDs.');
$withoutMobile = new Content(['image' => $image], ['desktop' => ['url' => '/desktop', 'kind' => 'image']]);
authCheck($withoutMobile->image('image') === ['src' => '/desktop', 'alt' => 'Garden', 'mobile' => null], 'An unresolved mobile reference must keep the desktop fallback.');
authCheck((new Content(['image' => $image], ['mobile' => ['url' => '/mobile']]))->image('image') === null, 'Mobile alone must not invent a desktop source.');
$malformed = new Content(['scalar' => 'x', 'broken' => ['id' => [], 'elements' => 'bad'], 'image' => ['mediaId' => []], 'items' => [null, 'bad']]);
authCheck($malformed->text('scalar', 'nested') === null && $malformed->container('broken') === null && $malformed->image('image') === null && $malformed->containers('items') === [], 'Malformed values must fail safely without casts or warnings.');
echo "Content accessors: typed values, nested scopes, general content, ordered galleries, responsive media and document isolation passed.\n";
