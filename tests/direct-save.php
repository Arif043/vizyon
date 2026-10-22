<?php

declare(strict_types=1);

use Vizyon\Feature\Content\Model\PageDraft;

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
echo "Direct saves: scoped snapshots, metadata, legacy isolation, initial sections and visibility passed.\n";
