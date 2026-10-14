<?php

declare(strict_types=1);

use Vizyon\Feature\Content\Model\{SectionInput, SectionDefaults};
use Vizyon\Shared\Http\ApiException;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$container = ['type' => 'container', 'label' => 'Karten', 'order' => 0, 'repeatable' => true,
    'initialInstances' => ['first', 'second'], 'elements' => ['text' => ['type' => 'text', 'label' => 'Text', 'order' => 0]]];
$definitions = ['cards' => $container]; $old = SectionDefaults::values($definitions, 'unit');
$parse = static fn (array $defs, array $values, array $previous): array => (new SectionInput(static fn ($definition, $value, $path) => $value))->values($defs, $values, $previous);
$cases = [];
$changed = $old; $changed['cards'] = array_reverse($changed['cards']); $cases[] = [$definitions, $changed];
$changed = $old; $changed['cards'][] = ['id' => 'new-card', 'elements' => ['text' => 'Neu']]; $cases[] = [$definitions, $changed];
$changed = $old; array_pop($changed['cards']); $cases[] = [$definitions, $changed];
$changed = $old; $changed['cards'][1]['id'] = $changed['cards'][0]['id']; $cases[] = [$definitions, $changed];
foreach ($cases as [$defs, $values]) {
    try { $parse($defs, $values, $old); throw new LogicException('Forbidden instance operation accepted.'); }
    catch (ApiException $error) { authCheck($error->status === 422 && $error->fields, 'Instance operations must have field errors.'); }
}
$allowed = ['cards' => [...$container, 'allowAdd' => true, 'allowDelete' => true, 'sortable' => true]];
$changed = $old; $changed['cards'] = array_reverse($changed['cards']);
authCheck($parse($allowed, $changed, $old) === $changed, 'Authorized reorder must preserve IDs and values.');
try { $parse([], [], $old); throw new LogicException('Removed saved data was silently discarded.'); }
catch (ApiException $error) { authCheck($error->status === 409, 'Config removal needs explicit migration.'); }
echo "Section instance permissions, stable identities and config migration protection checks passed.\n";
