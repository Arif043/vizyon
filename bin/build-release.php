<?php

declare(strict_types=1);

/** Builds the current working tree, verifies archive boundaries and records its integrity hash. */
$root = dirname(__DIR__); chdir($root);
$version = trim(file_get_contents($root . '/VERSION'));
if (!preg_match('/\A\d+\.\d+\.\d+(?:-(?:alpha|beta|rc)\.\d+)?\z/D', $version)) throw new RuntimeException('Invalid release version.');
$directory = $root . '/var/releases';
if (!is_dir($directory) && !mkdir($directory, 0700, true)) throw new RuntimeException('Cannot create release directory.');
$name = 'vizyon-core-' . $version; $file = $directory . '/' . $name . '.zip';
if (file_exists($file)) throw new RuntimeException('Release archive already exists; choose a new version or archive it before rebuilding.');
$build = proc_open(['npm', 'run', 'build:css'], [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes, $root);
if (!is_resource($build) || proc_close($build) !== 0) exit(1);
$process = proc_open(['composer', 'archive', '--format=zip', '--dir=' . $directory, '--file=' . $name], [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes, $root);
if (!is_resource($process) || proc_close($process) !== 0) exit(1);
$zip = new ZipArchive();
if ($zip->open($file) !== true) throw new RuntimeException('Cannot inspect release archive.');
try {
    for ($index = 0; $index < $zip->numFiles; $index++) {
        $path = $zip->getNameIndex($index);
        if (preg_match('~^(?:var|vendor|node_modules|tests|deploy|starter|\.git|\.impeccable)(?:/|$)|(?:^|/)(?:\.env(?:\..*)?|auth\.json|\.DS_Store|design-qa\.md)$~', $path)) throw new RuntimeException('Private or development content found in release archive.');
    }
    foreach (['VERSION', 'composer.json', 'src/Core/Environment.php', 'src/Api/Content.php', 'src/Feature/Content/Model/MediaValueResolver.php', 'docs/CONTENT-API.md', 'bin/vizyon', 'migrations/Version20261031090000.php', 'public/assets/css/theme.css', 'public/assets/css/dashboard.css', 'public/assets/vendor/quill/quill.js', 'public/assets/vendor/jimp/editor-worker.js'] as $required) {
        if ($zip->locateName($required) === false) throw new RuntimeException('Release archive is missing ' . $required);
    }
} finally { $zip->close(); }
chmod($file, 0600);
file_put_contents($file . '.sha256', hash_file('sha256', $file) . '  ' . basename($file) . "\n"); chmod($file . '.sha256', 0600);
fwrite(STDOUT, "Verified release archive: var/releases/{$name}.zip\nNo remote release or Git tag was created.\n");
