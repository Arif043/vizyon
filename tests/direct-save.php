<?php

declare(strict_types=1);

use Vizyon\Feature\Content\Model\PageDraft;
use Vizyon\Feature\Blog\Model\BlogPost;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';

// Existing installations may have older editing values that were never approved.
$page = new PageDraft('home', 'de-DE');
$page->replace('Visible title', []);
$page->publish(['hero' => ['text' => 'Visible hero'], 'contact' => ['text' => 'Visible contact']]);
$page->replace('Legacy unapproved title', []);
$page->section('contact', ['text' => 'Legacy unapproved contact'], []);
$page->saveSection('hero', ['text' => 'Saved hero'], []);
authCheck($page->publication()['sections']['hero']['text'] === 'Saved hero', 'Saving a section must update it immediately.');
authCheck($page->publication()['sections']['contact']['text'] === 'Visible contact', 'Section saves must not release unrelated legacy editing values.');
authCheck($page->publication()['title'] === 'Visible title', 'Section saves must not release legacy metadata.');
$page->saveMetadata('Saved title', ['description' => 'Saved SEO']);
authCheck($page->publication()['title'] === 'Saved title' && $page->publication()['seo']['description'] === 'Saved SEO', 'Saving metadata must update public title and SEO immediately.');
authCheck($page->publication()['sections']['contact']['text'] === 'Visible contact', 'Metadata saves must preserve the live sections.');
$page->saveSection('contact', ['text' => 'Saved contact'], []);
authCheck(!$page->publicationStatus()['hasUnpublishedChanges'], 'Once saved, there is no separate pending publication.');
$fresh = new PageDraft('new', 'en-GB');
authCheck($fresh->publication() === null, 'Reading must never publish existing records.');
$fresh->saveSection('hero', ['text' => 'First section'], []);
authCheck($fresh->publication()['sections'] === ['hero' => ['text' => 'First section']], 'A first section can be saved independently of other unfilled sections.');
$fresh->unpublish();
authCheck($fresh->publication() === null, 'Explicit visibility controls remain supported.');
$fresh->saveMetadata('Visible again', []);
authCheck($fresh->publication()['title'] === 'Visible again', 'Saving explicitly restores visibility.');
// lastmod (publishedAt) moves only when the public document changes.
$page = new PageDraft('stamp', 'de-DE');
$page->saveSection('hero', ['text' => 'Eins', 'list' => [['id' => 'a', 'elements' => ['x' => 1, 'y' => 2]]]], []);
$first = $page->publishedAt();
$page->saveSection('hero', ['list' => [['id' => 'a', 'elements' => ['y' => 2, 'x' => 1]]], 'text' => 'Eins'], []);
authCheck($page->publishedAt() === $first, 'Saving an unchanged section (even with reordered JSON keys) keeps lastmod.');
$page->saveMetadata('', []);
authCheck($page->publishedAt() === $first, 'Saving unchanged metadata keeps lastmod.');
$page->saveMetadata('Neu', []);
authCheck($page->publishedAt() !== $first, 'Changed metadata moves lastmod.');
$second = $page->publishedAt();
$page->saveSection('hero', ['text' => 'Zwei', 'list' => [['id' => 'a', 'elements' => ['x' => 1, 'y' => 2]]]], []);
authCheck($page->publishedAt() !== $second, 'Changed sections move lastmod.');
$third = $page->publishedAt();
$page->saveSection('hero', ['text' => 'Zwei', 'list' => [['id' => 'a', 'elements' => ['x' => 2, 'y' => 1]]]], []);
authCheck($page->publishedAt() !== $third, 'Swapped values are a real change.');
$post = new BlogPost('journal', 'journal', 'de-DE');
$post->content('Titel', 'Text', null, ['a' => 1], []); $post->publish(['a' => 1], 'titel');
$age = static function (string $field, string $time) use ($post): void { (new ReflectionProperty($post, $field))->setValue($post, new DateTimeImmutable($time)); };
$age('publishedAt', '2026-01-01 10:00:00 UTC'); $age('updatedAt', '2026-01-02 10:00:00 UTC');
$published = $post->publishedAt(); $changed = $post->toArray()['updatedAt'];
$post->content('Titel', 'Text', null, ['a' => 1], []); $post->publish(['a' => 1], 'titel');
authCheck($post->publishedAt() === $published && $post->toArray()['updatedAt'] === $changed, 'Saving an unchanged post keeps its date and lastmod.');
$post->content('Titel', 'Neuer Text', null, ['a' => 1], []); $post->publish(['a' => 1], 'titel');
authCheck($post->publishedAt() === $published && $post->toArray()['updatedAt'] !== $changed, 'Changed posts keep the date of their first publication and move lastmod.');
$post->unpublish();
authCheck($post->publishedAt() === null && $post->toArray()['publishedAt'] === null && $post->toArray()['status'] === 'draft', 'Hidden posts show no publication date.');
$post->publish(['a' => 1], 'titel');
authCheck($post->publishedAt() === $published, 'Showing a hidden post again keeps the date of its first publication.');
echo "Direct saves: scoped snapshots, metadata, legacy isolation, initial sections and visibility passed.\n";
