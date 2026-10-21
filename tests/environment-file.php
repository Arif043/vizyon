<?php

declare(strict_types=1);

use Vizyon\Core\{ApplicationFactory, Environment};

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-env-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
$keys = ['DATABASE_WRITE_URL', 'VIZYON_ENV_LITERAL', 'VIZYON_ENV_EMPTY', 'VIZYON_ENV_PRESET', 'VIZYON_ENV_INVALID']; $previous = [];
foreach ($keys as $key) { $previous[$key] = getenv($key); putenv($key); }
try {
    file_put_contents($directory . '/.env', "DATABASE_WRITE_URL='sqlite:///:memory:'\nVIZYON_ENV_LITERAL='\$(no-execution) \$HOME # literal'\nVIZYON_ENV_EMPTY=\nVIZYON_ENV_PRESET=file\n");
    putenv('VIZYON_ENV_PRESET=process');
    $settings = ApplicationFactory::container($directory)->get('settings');
    authCheck($settings['database_url'] === 'sqlite:///:memory:', 'HTTP and CLI containers must load the project .env.');
    authCheck(getenv('VIZYON_ENV_LITERAL') === '$(no-execution) $HOME # literal' && getenv('VIZYON_ENV_EMPTY') === '', 'Values must remain literal, including empty values.');
    authCheck(getenv('VIZYON_ENV_PRESET') === 'process', 'Process values must take precedence.');
    file_put_contents($directory . '/.env', "VIZYON_ENV_INVALID=partial\nINVALID LINE\n");
    try { Environment::load($directory); throw new LogicException('Malformed .env accepted.'); }
    catch (RuntimeException) { authCheck(getenv('VIZYON_ENV_INVALID') === false, 'Invalid files must not partially mutate the environment.'); }
    mkdir($directory . '/child'); Environment::load($directory . '/child');
    authCheck(getenv('VIZYON_ENV_INVALID') === false, 'A child installation must not import its parent .env.');
    file_put_contents($directory . '/.env', 'VIZYON_ENV_INVALID="unterminated');
    try { Environment::load($directory); throw new LogicException('Malformed quotes accepted.'); } catch (RuntimeException) {}
    rmdir($directory . '/child');
} finally {
    foreach ($previous as $key => $value) putenv($value === false ? $key : $key . '=' . $value);
    unlink($directory . '/.env'); rmdir($directory);
}
echo "Project .env loading, process precedence, literal values, validation and isolation passed.\n";
