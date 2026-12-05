<?php

declare(strict_types=1);

use Vizyon\Feature\General\Model\SeoSettings;
use Vizyon\Shared\Http\ApiException;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
try {
    SeoSettings::fromInput(['websiteName' => str_repeat('x', 201), 'googleVerification' => '<meta content="code">',
        'description' => str_repeat('x', 501), 'translations' => ['en-GB' => ['publisherName' => 'forbidden']]]);
    throw new RuntimeException('Invalid settings accepted.');
} catch (ApiException $error) {
    authCheck(isset($error->fields['websiteName'], $error->fields['googleVerification'], $error->fields['description'],
        $error->fields['translations.en-GB']), 'Return every invalid field, including translated settings.');
    authCheck(str_contains($error->fields['websiteName'], '200'), 'Explain the name length limit.');
}
try {
    SeoSettings::fromInput(['translations' => ['en-GB' => ['websiteName' => str_repeat('x', 201)]]]);
    throw new RuntimeException('Invalid translation accepted.');
} catch (ApiException $error) {
    authCheck(isset($error->fields['translations.en-GB.websiteName']), 'Translated field errors need stable paths.');
}
authCheck(SeoSettings::fromInput(['description' => "One\nTwo"])->values['description'] === 'One Two', 'Preserve normalization.');
$legacy = SeoSettings::fromInput(['description' => 'Keep', 'twitterSite' => '@oldaccount', 'twitterCard' => 'summary']);
authCheck(!isset($legacy->values['twitterSite'], $legacy->values['twitterCard']) && count($legacy->tags()) === 1,
    'Retired Twitter settings must not break stored JSON or appear in the current metadata contract.');
$retired = SeoSettings::fromInput(['titleTemplate' => '{Seitentitel} – Alt', 'translations' => ['en-GB' => ['titleTemplate' => 'Old', 'description' => 'EN']]]);
authCheck(!isset($retired->values['titleTemplate']) && $retired->localized('en-GB')->values['description'] === 'EN',
    'The retired title template must not break stored JSON or reach the head.');
echo "Actionable, aggregate and localized SEO validation checks passed.\n";
