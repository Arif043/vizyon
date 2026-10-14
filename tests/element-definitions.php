<?php

declare(strict_types=1);

use Vizyon\Feature\Content\Model\{ElementDefinitions, PageView};
use Vizyon\Feature\Content\Service\ContentCatalog;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';

$text = ['type' => 'text', 'label' => 'Titel', 'order' => 0];
$container = ['type' => 'container', 'label' => 'Leistungen', 'order' => 1, 'repeatable' => true,
    'allowAdd' => true, 'initialInstances' => ['first'], 'elements' => ['title' => $text]];
$valid = ElementDefinitions::map(['cards' => $container, 'title' => $text]);
authCheck(array_keys($valid) === ['title', 'cards'], 'Definitions must be recursively sorted.');
$invalid = [
    ['bad' => [...$text, 'type' => 'html']],
    ['bad' => [...$text, 'unexpected' => true]],
    ['bad' => [...$container, 'maxInstances' => 0]],
    ['bad' => [...$container, 'initialInstances' => ['same', 'same']]],
    ['bad' => [...$container, 'repeatable' => false]],
    ['bad' => [...$text, 'type' => 'number', 'validation' => ['minimum' => 5, 'maximum' => 1]]],
    ['bad' => [...$text, 'type' => 'date', 'validation' => ['minimum' => '2026-02-30']]],
    ['bad' => [...$text, 'type' => 'link', 'validation' => ['schemes' => ['javascript']]]],
    ['bad' => [...$text, 'type' => 'image', 'validation' => ['maxBytes' => 999999999]]],
];
$deep = $text;
for ($i = 0; $i < 14; $i++) $deep = ['type' => 'container', 'label' => 'Tiefe', 'order' => 0, 'elements' => ['child' => $deep]];
$invalid[] = ['deep' => $deep];
foreach ($invalid as $case) {
    try { ElementDefinitions::map($case); throw new LogicException('Invalid config was accepted.'); }
    catch (RuntimeException) {}
}
$catalog = (new ContentCatalog(dirname(__DIR__) . '/docs/examples/greenpanorama.cms.json'))->read();
$page = PageView::detail('services', $catalog['pages']['services'], null, 'de-DE', 'Test');
$definition = (array) $page['sections'][0]['definitions'];
authCheck(isset($definition['services']['elements']['details']['elements']['items']), 'Page API must expose recursive section definitions.');
echo "Element definitions, recursive forms contract, limits and unsafe configuration checks passed.\n";
