<?php

declare(strict_types=1);

namespace Vizyon\Core;

use Vizyon\Feature\Auth\Service\AdminRecovery;

/** Keeps plaintext passwords out of command arguments, logs and shell history. */
final class RecoveryCommand
{
    /** Accepts a hidden interactive prompt or an explicit single-line stdin stream. */
    public static function run(array $arguments): void
    {
        if (PHP_SAPI !== 'cli' || !isset($arguments[2]) || count($arguments) > 4
            || (isset($arguments[3]) && $arguments[3] !== '--password-stdin')) throw new \InvalidArgumentException('vizyon admin:recover USERNAME [--password-stdin]');
        $stdin = ($arguments[3] ?? '') === '--password-stdin';
        $password = $stdin ? self::line() : self::prompt();
        try {
            ApplicationFactory::container(getcwd())->get(AdminRecovery::class)->recover($arguments[2], $password);
            fwrite(STDOUT, "Administrator-Passwort geändert. Vorhandene Sitzungen und API-Tokens wurden widerrufen.\n");
        } finally { unset($password); }
    }
    private static function line(): string
    {
        $line = fgets(STDIN, 1024);
        if ($line === false) throw new \RuntimeException('Kein Passwort auf stdin erhalten.');
        return rtrim($line, "\r\n");
    }
    private static function prompt(): string
    {
        if (!stream_isatty(STDIN) || !stream_isatty(STDERR)) throw new \RuntimeException('Ein Terminal oder --password-stdin ist erforderlich.');
        $state = shell_exec('stty -g < /dev/tty');
        if (!$state || !preg_match('/\A[a-zA-Z0-9_:;=.-]+\s*\z/D', $state)) throw new \RuntimeException('Verdeckte Passworteingabe ist nicht verfügbar.');
        try {
            exec('stty -echo < /dev/tty', $output, $status);
            if ($status !== 0) throw new \RuntimeException('Passworteingabe konnte nicht geschützt werden.');
            fwrite(STDERR, 'Neues Passwort: '); $password = self::line();
            fwrite(STDERR, "\nWiederholen: "); $confirmation = self::line();
            if ($password !== $confirmation) throw new \RuntimeException('Die Passwörter stimmen nicht überein.');
            return $password;
        } finally { exec('stty ' . escapeshellarg(trim($state)) . ' < /dev/tty'); fwrite(STDERR, "\n"); }
    }
}
