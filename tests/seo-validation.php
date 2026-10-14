<?php

declare(strict_types=1);

use Vizyon\Feature\General\Model\SeoSettings;
use Vizyon\Shared\Http\ApiException;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
try {
    SeoSettings::fromInput(['titleTemplate' => 'Nur ein Titel', 'googleVerification' => '<meta content="code">',
        'description' => str_repeat('x', 501), 'translations' => ['en-GB' => ['twitterSite' => 'forbidden']]]);
    throw new RuntimeException('Invalid settings accepted.');
} catch (ApiException $error) {
    authCheck(isset($error->fields['titleTemplate'], $error->fields['googleVerification'], $error->fields['description'],
        $error->fields['translations.en-GB']), 'Return every invalid field, including translated settings.');
    authCheck(str_contains($error->fields['titleTemplate'], '{Seitentitel}'), 'Explain how to repair title templates.');
}
try {
    SeoSettings::fromInput(['translations' => ['en-GB' => ['titleTemplate' => '{unknown}']]]);
    throw new RuntimeException('Invalid translation accepted.');
} catch (ApiException $error) {
    authCheck(isset($error->fields['translations.en-GB.titleTemplate']), 'Translated field errors need stable paths.');
}
authCheck(SeoSettings::fromInput(['description' => "One\nTwo"])->values['description'] === 'One Two', 'Preserve normalization.');
echo "Actionable, aggregate and localized SEO validation checks passed.\n";
