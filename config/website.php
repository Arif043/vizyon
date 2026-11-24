<?php

declare(strict_types=1);

// LOCAL DEMO WEBSITE for testing the CMS (incl. "Vorschau"). Not for release:
// restore the empty register (`return [];`) before committing.
// Templates: templates/website/demo*.php, styles: public/demo/demo.css.
return [
    'home' => ['path' => '/', 'template' => 'website/demo'],
    'services' => ['path' => '/leistungen', 'template' => 'website/demo'],
    'journal' => ['path' => '/journal', 'template' => 'website/demo', 'postTemplate' => 'website/demo', 'listPosts' => true],
    'contact' => ['path' => '/kontakt', 'template' => 'website/demo'],
    'legal' => ['path' => '/impressum', 'template' => 'website/demo'],
];
