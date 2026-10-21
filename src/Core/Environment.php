<?php

declare(strict_types=1);

namespace Vizyon\Core;

/** Loads literal project-local settings without executing expressions or replacing process values. */
final class Environment
{
    /** Missing files are valid for deployments supplying process environment variables. */
    public static function load(string $project): void
    {
        $file = $project . '/.env';
        if (!file_exists($file)) return;
        $text = @file_get_contents($file, false, null, 0, 131073);
        if ($text === false || strlen($text) > 131072) throw new \RuntimeException('Die .env konnte nicht gelesen werden (maximal 128 KiB).');
        $values = [];
        foreach (preg_split('/\r\n|\n|\r/', $text) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) continue;
            if (!preg_match('/\A([A-Z][A-Z0-9_]*)\s*=\s*(.*)\z/D', $line, $match)) throw new \RuntimeException('Ungültiger Eintrag in .env.');
            $values[$match[1]] = self::value($match[2]);
        }
        foreach ($values as $key => $value) if (getenv($key) === false) putenv($key . '=' . $value);
    }

    private static function value(#[\SensitiveParameter] string $value): string
    {
        if (str_contains($value, "\0")) throw new \RuntimeException('Ungültiger Wert in .env.');
        if ($value !== '' && in_array($value[0], ['"', "'"], true)) {
            $quote = preg_quote($value[0], '/');
            if (!preg_match('/\A' . $quote . '(.*)' . $quote . '(?:\s+#.*)?\z/D', $value, $match)) throw new \RuntimeException('Ungültige Anführungszeichen in .env.');
            return $match[1];
        }
        return rtrim(preg_replace('/\s+#.*$/', '', $value));
    }
}
