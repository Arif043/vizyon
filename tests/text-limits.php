<?php

declare(strict_types=1);

use Vizyon\Feature\Content\Model\{ContentText, ElementDefinitions};
use Vizyon\Shared\Http\ApiException;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';

$definition = ['type' => 'text', 'label' => 'Long text', 'order' => 0, 'multiline' => true,
    'validation' => ['maxLength' => 500000]];
authCheck(ElementDefinitions::map(['text' => $definition])['text'] === $definition, 'Config must allow an explicit 500,000-character limit.');
foreach (['a', 'ä', '😀'] as $character) {
    $text = str_repeat($character, 500000); $errors = [];
    authCheck(ContentText::value($text, $definition, 'text', $errors) === $text && !$errors, 'Exactly 500,000 Unicode characters must be accepted.');
    ContentText::value($text . $character, $definition, 'text', $errors);
    authCheck(isset($errors['text']), '500,001 characters must be rejected.');
}
foreach ([[], ['maxLength' => 20]] as $rules) {
    $errors = []; ContentText::value(str_repeat('a', $rules ? 21 : 10001), ['validation' => $rules], 'text', $errors);
    authCheck(isset($errors['text']), 'The default 10,000 and smaller configured limits must remain enforced.');
}
foreach ([['maxLength' => 500001], ['minLength' => 500001, 'maxLength' => 500000]] as $rules) {
    try { ContentText::definition([...$definition, 'validation' => $rules]); throw new LogicException('Unbounded config accepted.'); }
    catch (ApiException $error) { authCheck($error->status === 503, 'Config above the hard cap must fail.'); }
}
$schema = json_decode(file_get_contents(dirname(__DIR__) . '/docs/schema/cms-config.schema.json'), true, 512, JSON_THROW_ON_ERROR);
foreach (['minLength', 'maxLength'] as $key) authCheck($schema['$defs']['textRules']['properties'][$key]['maximum'] === 500000, 'JSON Schema must match the server hard cap.');
echo "Configured text cap: ASCII/Unicode boundaries, smaller/default limits and JSON Schema passed.\n";
