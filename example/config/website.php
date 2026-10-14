<?php

declare(strict_types=1);

use Vizyon\Feature\Content\Service\ContentCatalog;

// The example renders every configured page; real sites select their own templates.
$pages = [];
foreach ((new ContentCatalog(__DIR__ . '/cms.json'))->read()['pages'] as $key => $page) {
    $pages[$key] = array_intersect_key($page, ['path' => true, 'paths' => true]);
    $pages[$key]['template'] = 'website/page';
}
return $pages;
