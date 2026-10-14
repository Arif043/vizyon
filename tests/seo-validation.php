<?php

declare(strict_types=1);

use Vizyon\Feature\General\Model\SeoSettings;
use Vizyon\Shared\Http\ApiException;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
try {
    SeoSettings::fromInput(['titleTemplate' => str_repeat('x', 301), 'googleVerification' => '<meta content="code">',
        'description' => str_repeat('x', 501), 'translations' => ['en-GB' => ['publisherName' => 'forbidden']]]);
    throw new RuntimeException('Invalid settings accepted.');
} catch (ApiException $error) {
    authCheck(isset($error->fields['titleTemplate'], $error->fields['googleVerification'], $error->fields['description'],
        $error->fields['translations.en-GB']), 'Return every invalid field, including translated settings.');
    authCheck(str_contains($error->fields['titleTemplate'], '300'), 'Explain the title length limit.');
}
try {
    SeoSettings::fromInput(['translations' => ['en-GB' => ['titleTemplate' => str_repeat('x', 301)]]]);
    throw new RuntimeException('Invalid translation accepted.');
} catch (ApiException $error) {
    authCheck(isset($error->fields['translations.en-GB.titleTemplate']), 'Translated field errors need stable paths.');
}
authCheck(SeoSettings::fromInput(['description' => "One\nTwo"])->values['description'] === 'One Two', 'Preserve normalization.');
$legacy = SeoSettings::fromInput(['description' => 'Keep', 'twitterSite' => '@oldaccount', 'twitterCard' => 'summary']);
authCheck(!isset($legacy->values['twitterSite'], $legacy->values['twitterCard']) && count($legacy->tags()) === 1,
    'Retired Twitter settings must not break stored JSON or appear in the current metadata contract.');
foreach (['Mein beliebiger Titel', '{Website-Name}', 'Text mit {beliebigen Klammern}'] as $title) {
    $seo = SeoSettings::fromInput(['titleTemplate' => $title, 'translations' => ['en-GB' => ['titleTemplate' => $title]]]);
    authCheck($seo->values['titleTemplate'] === $title && $seo->localized('en-GB')->values['titleTemplate'] === $title, 'Accept free text in all languages.');
}
echo "Actionable, aggregate and localized SEO validation checks passed.\n";
