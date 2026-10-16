<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Service\{PasswordHasher, PasswordPepper};
use Vizyon\Shared\Http\ApiException;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';

$directory = sys_get_temp_dir() . '/vizyon-pepper-check-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
$assertUnavailable = function (callable $operation): void {
    try { $operation(); throw new RuntimeException('Unsafe secret operation succeeded.'); }
    catch (ApiException $error) { authCheck($error->status === 503 && $error->errorCode === 'password_pepper_unavailable', 'Fail closed with a safe configuration error.'); }
};
try {
    $mayInitialize = true;
    $store = new PasswordPepper($directory . '/installation-a', function () use (&$mayInitialize): bool { return $mayInitialize; });
    $hasher = new PasswordHasher($store);
    $password = "A & unicode-é password";
    $assertUnavailable(fn () => $store->read());
    authCheck(!is_dir($directory . '/installation-a'), 'Reading a missing secret must not initialize it.');
    authCheck(!$hasher->verify('unknown', null), 'Unknown-account verification must not require or generate secrets.');
    $first = $hasher->hash($password);
    $mayInitialize = false;
    $secret = $store->read();
    $second = $hasher->hash($password);
    authCheck(strlen($secret) === 32 && $first !== $second, 'Use 32 random bytes and retain a unique salt per hash.');
    authCheck(strlen($first) <= 255 && str_starts_with($first, PasswordHasher::FORMAT), 'Versioned envelopes fit the existing column.');
    authCheck($hasher->verify($password, $first) && !$hasher->verify('wrong', $first), 'Only the correct password verifies.');
    authCheck(!password_verify($password, $first) && !str_contains($first, base64_encode($secret)), 'The database must not contain the key or a directly usable plain-password hash.');
    authCheck(!$hasher->needsRehash($first), 'Current versioned hashes should not be rewritten on every login.');
    authCheck((fileperms($directory . '/installation-a/password-pepper') & 0777) === 0600, 'Secret files must be owner-only.');
    $fresh = new PasswordHasher(new PasswordPepper($directory . '/installation-a', static fn () => false));
    authCheck($fresh->verify($password, $first), 'A fresh service instance must use the same installation key.');
    $legacy = password_hash($password, PASSWORD_DEFAULT);
    authCheck($hasher->verify($password, $legacy) && $hasher->needsRehash($legacy), 'Legacy hashes remain verifiable and request an upgrade.');
    authCheck(!$hasher->verify('wrong', $legacy), 'Legacy migration cannot bypass password verification.');
    $other = new PasswordPepper($directory . '/installation-b', static fn () => true);
    $other->forHashing();
    authCheck(!hash_equals($secret, $other->read()), 'Different installations need independent secrets.');
    $assertUnavailable(fn () => (new PasswordHasher($other))->verify($password, $first));
    $assertUnavailable(fn () => $hasher->verify($password, 'vzp2$invalid$hash'));
    unlink($directory . '/installation-a/password-pepper');
    $assertUnavailable(fn () => $hasher->verify($password, $first));
    $assertUnavailable(fn () => $hasher->hash('another password'));
    authCheck(!file_exists($directory . '/installation-a/password-pepper'), 'Lost used secrets must never be silently regenerated.');
    file_put_contents($directory . '/installation-a/password-pepper', $secret);
    chmod($directory . '/installation-a/password-pepper', 0600);
    authCheck($fresh->verify($password, $first), 'Restoring the original backup recovers verification.');
    chmod($directory . '/installation-a/password-pepper', 0644);
    $assertUnavailable(fn () => $store->read());
    chmod($directory . '/installation-a/password-pepper', 0600);
    file_put_contents($directory . '/installation-a/password-pepper', 'truncated');
    $assertUnavailable(fn () => $hasher->hash($password));
    authCheck(file_get_contents($directory . '/installation-a/password-pepper') === 'truncated', 'Never overwrite a corrupt secret.');
    unlink($directory . '/installation-a/password-pepper');
    symlink($directory . '/installation-b/password-pepper', $directory . '/installation-a/password-pepper');
    $assertUnavailable(fn () => $store->read());
    mkdir($directory . '/public');
    $publicStore = new PasswordPepper($directory . '/public/secrets', static fn () => true, $directory . '/public');
    $assertUnavailable(fn () => $publicStore->forHashing());
    authCheck(!file_exists($directory . '/public/secrets/password-pepper'), 'Never publish secret material below the document root.');
    if (function_exists('pcntl_fork')) {
        $children = [];
        for ($index = 0; $index < 2; $index++) {
            $pid = pcntl_fork();
            authCheck($pid !== -1, 'Could not fork secret initialization test.');
            if ($pid === 0) {
                $parallel = new PasswordPepper($directory . '/parallel', static fn () => true);
                file_put_contents($directory . '/result-' . $index, hash('sha256', $parallel->forHashing()));
                exit(0);
            }
            $children[] = $pid;
        }
        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
            authCheck(pcntl_wifexited($status) && pcntl_wexitstatus($status) === 0, 'Parallel initialization worker failed.');
        }
        authCheck(file_get_contents($directory . '/result-0') === file_get_contents($directory . '/result-1'), 'Concurrent initialization must publish exactly one secret.');
    }
} finally {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $item) { if ($item->isDir() && !$item->isLink()) rmdir($item->getPathname()); else unlink($item->getPathname()); }
    rmdir($directory);
}
echo "Password pepper generation, isolation, salting, verification, legacy upgrade, loss, corruption, permissions and document-root checks passed.\n";
