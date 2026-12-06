<?php

declare(strict_types=1);

use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Shared\Http\ApiException;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$file = sys_get_temp_dir() . '/vizyon-appointments-' . bin2hex(random_bytes(6)) . '.json';
$base = ['schemaVersion' => 1, 'revision' => 'appointments', 'general' => [], 'content' => []];
$read = function (array $config) use ($file): array {
    file_put_contents($file, json_encode($config));
    return (new ContentCatalog($file))->read();
};
try {
    authCheck((new ContentCatalog($file))->read()['appointments'] === ['enabled' => false], 'Without cms.json appointments are off.');
    authCheck($read($base)['appointments'] === ['enabled' => false], 'Without the block appointments are off.');
    authCheck($read($base + ['appointments' => ['enabled' => true]])['appointments'] === ['enabled' => true], 'The block enables appointments.');
    authCheck($read($base + ['appointments' => ['enabled' => false]])['appointments'] === ['enabled' => false], 'The block can disable appointments.');
    foreach ([['enabled' => 'yes'], [], ['enabled' => true, 'extra' => 1], true] as $invalid) {
        try {
            $read($base + ['appointments' => $invalid]);
            authCheck(false, 'Invalid appointment blocks must be rejected.');
        } catch (ApiException $error) {
            authCheck($error->getMessage() !== '', 'Invalid configuration reports an error.');
        }
    }
} finally {
    @unlink($file);
}
echo "Appointments config: default off, enable, disable and strict validation passed.\n";
