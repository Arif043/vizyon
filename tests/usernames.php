<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Model\{Credentials, Username};
use Vizyon\Shared\Http\ApiException;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
foreach (['Ada.Lovelace' => 'ada.lovelace', '  EDITOR_1  ' => 'editor_1', 'abc' => 'abc', str_repeat('a', 64) => str_repeat('a', 64)] as $input => $expected) {
    authCheck(Username::fromInput(['username' => $input])->value === $expected, 'Usernames must have a canonical case-insensitive representation.');
}
foreach ([null, [], 123, '', '  ', 'ab', str_repeat('a', 65), 'user@example.test', 'with spaces', 'ümlaut', '-admin', '.admin', "abc\0", '<script>', 'admin/other'] as $value) {
    try { Username::fromInput(['username' => $value]); throw new RuntimeException('Invalid username accepted.'); }
    catch (ApiException $error) { authCheck($error->status === 422 && $error->errorCode === 'invalid_username', 'Invalid account identifiers need a specific validation error.'); }
}
try { Credentials::fromInput(['email' => 'old@example.test', 'password' => 'password-123']); throw new RuntimeException('Email login must no longer be supported.'); }
catch (ApiException $error) { authCheck($error->status === 422, 'Legacy email-only payloads must fail, not silently authenticate.'); }
$credentials = Credentials::fromInput(['username' => ' EDITOR ', 'password' => 'password-123']);
authCheck($credentials->username === 'editor', 'Login and registration must share username normalization.');
echo "Usernames: canonicalization, boundaries, allowed characters and removal of email login passed.\n";
