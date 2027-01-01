<?php

declare(strict_types=1);

// Pages of the example website; every page renders templates/website/site.php with its body from pages/<key>.php.
return [
    'home' => ['path' => '/', 'template' => 'website/site'],
    'guide' => ['path' => '/ratgeber', 'template' => 'website/site', 'postTemplate' => 'website/site', 'listPosts' => true],
    'booking' => ['path' => '/termin', 'template' => 'website/site'],
    'thanks' => ['path' => '/danke', 'template' => 'website/site'],
    'landing' => ['path' => '/landing', 'template' => 'website/site'],
    'imprint' => ['path' => '/impressum', 'template' => 'website/site'],
    'privacy' => ['path' => '/datenschutz', 'template' => 'website/site'],
];
