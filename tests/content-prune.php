<?php

declare(strict_types=1);

use Vizyon\Feature\Content\Model\{PageDraft, StoredElements};

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';

// The config keeps heading and a repeatable list; "email" and the list's "note" were removed from it.
$definitions = [
    'heading' => ['type' => 'text'],
    'items' => ['type' => 'container', 'repeatable' => true, 'elements' => ['name' => ['type' => 'text']]],
    'box' => ['type' => 'container', 'elements' => ['label' => ['type' => 'text']]],
];
$stored = [
    'heading' => 'Kontakt', 'email' => 'old@example.test',
    'items' => [['id' => 'a', 'elements' => ['name' => 'Eins', 'note' => 'alt']], ['id' => 'b', 'elements' => ['name' => 'Zwei']]],
    'box' => ['id' => 'single', 'elements' => ['label' => 'Box', 'hint' => 'alt']],
    'photo' => ['mediaId' => 'm1', 'alt' => 'Bild'],
];
$elements = new StoredElements();
$pruned = $elements->prune($definitions, $stored, 'home@de-DE.contact');
authCheck(!array_key_exists('email', $pruned) && $pruned['heading'] === 'Kontakt', 'A removed field is dropped, defined ones stay.');
authCheck($pruned['items'][0]['elements'] === ['name' => 'Eins'] && $pruned['items'][1]['elements'] === ['name' => 'Zwei'], 'Removed fields inside repeatable containers are dropped.');
authCheck($pruned['box'] === ['id' => 'single', 'elements' => ['label' => 'Box']], 'Removed fields inside single containers are dropped, the instance id stays.');
authCheck($pruned['photo'] === $stored['photo'] && $elements->kept() === ['home@de-DE.contact.photo'], 'Removed fields that reference media are kept and reported.');
authCheck($elements->removed() === ['home@de-DE.contact.email', 'home@de-DE.contact.items.0.note', 'home@de-DE.contact.box.hint'], 'Every removed path is reported.');
authCheck((new StoredElements())->prune($definitions, ['heading' => 'x'], 'p') === ['heading' => 'x'], 'Clean values stay unchanged.');

// Pruning rewrites draft and public sections but keeps the public timestamp, as visitors see no change.
$page = new PageDraft('home', 'de-DE');
$page->saveSection('contact', ['heading' => 'Kontakt', 'email' => 'old@example.test'], []);
$stamp = $page->publishedAt();
$page->prune(['contact' => ['heading' => 'Kontakt']], ['contact' => ['heading' => 'Kontakt']]);
authCheck($page->sections() === ['contact' => ['heading' => 'Kontakt']] && $page->publication()['sections'] === ['contact' => ['heading' => 'Kontakt']], 'Draft and public sections are cleaned.');
authCheck($page->publishedAt() === $stamp && $page->locale() === 'de-DE', 'Pruning keeps the public timestamp.');
$hidden = new PageDraft('withdrawn', 'de-DE');
$hidden->prune(['contact' => ['heading' => 'x']], ['contact' => ['heading' => 'x']]);
authCheck($hidden->publication() === null, 'Pruning never publishes a page.');
echo "Content prune: removed fields in sections and containers, media kept, draft and public values cleaned without publishing.\n";
