<?php

declare(strict_types=1);

// Integration fixtures must never create, inspect or overwrite an installation's real secret.
$pepperFixtureDirectory = sys_get_temp_dir() . '/vizyon-test-pepper-' . bin2hex(random_bytes(8));
mkdir($pepperFixtureDirectory, 0700);
putenv('AUTH_PEPPER_DIRECTORY=' . $pepperFixtureDirectory);
$pepperFixtureOwner = getmypid();
register_shutdown_function(static function () use ($pepperFixtureDirectory, $pepperFixtureOwner): void {
    if (getmypid() !== $pepperFixtureOwner) return;
    foreach (glob($pepperFixtureDirectory . '/*') ?: [] as $file) if (is_file($file) || is_link($file)) unlink($file);
    rmdir($pepperFixtureDirectory);
});
