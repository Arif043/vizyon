<?php

declare(strict_types=1);

use Vizyon\Feature\General\Model\{PresentationSettings, WebsiteLanguages};
use Vizyon\Feature\Localization\Service\WebsiteRouter;
use Vizyon\Shared\Http\ApiException;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$pages = ['home' => ['paths' => ['de-DE' => '/', 'en-GB' => '/']],
    'services' => ['paths' => ['de-DE' => '/leistungen', 'en-GB' => '/services']],
    'german_only' => ['paths' => ['de-DE' => '/nur-deutsch']]];
$base = ['language' => 'de-DE', 'timezone' => '', 'dateFormat' => '', 'timeFormat' => ''];
$single = PresentationSettings::fromInput($base)->values;
$multi = PresentationSettings::fromInput([...$base, 'languages' => ['de-DE', 'en-GB']])->values;
$router = new WebsiteRouter($single, $pages);
authCheck($router->url('home') === '/' && $router->url('services') === '/leistungen', 'One language must never need a prefix.');
authCheck($router->resolve('/de/leistungen')['canonicalPath'] === '/leistungen'
    && $router->resolve('/de/leistungen')['redirectStatus'] === 301, 'Old prefixes must redirect after switching to one language.');
authCheck($router->resolve('/leistungen')['redirectStatus'] === null, 'Canonical routes must not redirect.');
$router = new WebsiteRouter($multi, $pages);
authCheck($router->url('services') === '/de/leistungen' && $router->url('services', 'en-GB') === '/en/services', 'URLs must use locale-specific paths.');
authCheck($router->url('home', 'en-GB') === '/en/', 'Translated homepages need stable canonical paths.');
authCheck($router->resolve('/leistungen')['redirectStatus'] === 301 && $router->resolve('/')['canonicalPath'] === '/de/', 'Legacy unprefixed paths must redirect to the default language.');
authCheck($router->resolve('/en')['canonicalPath'] === '/en/', 'Slashless language roots must redirect without loops.');
authCheck($router->resolve('/en/services')['pageKey'] === 'services' && $router->resolve('/en/services')['locale'] === 'en-GB', 'Language switching must retain page identity.');
authCheck($router->resolve('/en/leistungen') === null && $router->resolve('/en/nur-deutsch') === null
    && $router->resolve('/missing') === null && $router->resolve('/login') === null, 'Unknown paths and missing translations must not silently fall back.');
foreach (['//evil.example', '/%2e%2e/foo', '/de/../foo', '/services?x=1', '/foo#bar'] as $bad) {
    try { $router->resolve($bad); throw new RuntimeException('Unsafe path accepted.'); }
    catch (InvalidArgumentException) {}
}
try { $router->url('german_only', 'en-GB'); throw new RuntimeException('Missing locale accepted.'); }
catch (InvalidArgumentException) {}
try { new WebsiteRouter($multi, ['a' => ['path' => '/same'], 'b' => ['path' => '/same']]); throw new RuntimeException('Duplicate path accepted.'); }
catch (InvalidArgumentException) {}
try { new WebsiteRouter($single, ['home' => ['path' => '/'], 'collision' => ['path' => '/de']]); throw new RuntimeException('Ambiguous language path accepted.'); }
catch (InvalidArgumentException) {}
$regional = PresentationSettings::fromInput([...$base, 'languages' => ['de-DE', 'de-AT', 'en-US']])->values;
$prefixes = array_column(WebsiteLanguages::policy($regional)['languages'], 'prefix');
authCheck($prefixes === ['de', 'de-at', 'en-us'], 'Regional prefixes must remain unique and stable.');
foreach ([['languages' => ['de-DE', 'de-DE']], ['languages' => ['en-GB']], ['languages' => null], ['languages' => ['xx-XX']]] as $invalid) {
    try { PresentationSettings::fromInput([...$base, ...$invalid]); throw new RuntimeException('Invalid language policy accepted.'); }
    catch (ApiException $error) { authCheck($error->status === 422, 'Policies must return validation errors.'); }
}
echo "Single/multiple-language routing, redirects, identity, regional prefixes and safety checks passed.\n";

foreach (['/admin', '/admin/users', '/api/v1/test', '/assets/css', '/media/icon', '/health', '/login', '/register'] as $reserved) {
    foreach ([$single, $multi, PresentationSettings::emptyValues()] as $presentation) {
        try { new WebsiteRouter($presentation, ['collision' => ['path' => $reserved]]); throw new RuntimeException('Reserved path accepted.'); }
        catch (InvalidArgumentException) {}
    }
}
authCheck((new WebsiteRouter($single, ['allowed' => ['path' => '/administrator']]))->url('allowed') === '/administrator', 'Only complete namespace segments are reserved.');
