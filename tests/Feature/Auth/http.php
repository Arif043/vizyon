<?php

declare(strict_types=1);

require __DIR__ . '/helpers.php';
$base = getenv('AUTH_TEST_BASE_URL') ?: '';
authCheck($base !== '', 'Set AUTH_TEST_BASE_URL to an isolated test server.');
$curl = curl_init();
curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '', CURLOPT_TIMEOUT => 10]);
$headers = [];
curl_setopt($curl, CURLOPT_HEADERFUNCTION, static function ($curl, string $line) use (&$headers): int {
    $headers[] = trim($line);

    return strlen($line);
});
try {
    $session = nativeAuthRequest($curl, $base, 'GET', '/session');
    $cookieBefore = implode(' ', $headers);
    authCheck(str_contains($cookieBefore, 'HttpOnly') && str_contains($cookieBefore, 'SameSite=Lax'), 'Cookie flags missing.');
    $headers = [];
    $login = nativeAuthRequest($curl, $base, 'POST', '/login', [
        'email' => 'admin@example.com', 'password' => 'correct-password-123',
    ], $session['data']['csrfToken']);
    authCheck($login['data']['user']['admin'], 'HTTP admin login failed.');
    authCheck($session['data']['csrfToken'] !== $login['data']['csrfToken'], 'HTTP CSRF token was not rotated.');
    preg_match('/vizyon_session=([^;]+)/', $cookieBefore, $previousId);
    preg_match('/vizyon_session=([^;]+)/', implode(' ', $headers), $currentId);
    authCheck(isset($previousId[1], $currentId[1]) && $previousId[1] !== $currentId[1], 'Native session ID must rotate.');
    $session = nativeAuthRequest($curl, $base, 'GET', '/session');
    authCheck($session['data']['user']['email'] === 'admin@example.com', 'Cookie login must persist across requests.');
    nativeAuthRequest($curl, $base, 'POST', '/logout', [], $session['data']['csrfToken']);
    $session = nativeAuthRequest($curl, $base, 'GET', '/session');
    authCheck($session['data']['user'] === null, 'HTTP logout must invalidate authentication.');
} finally {
    unset($curl);
}
echo "Native session HTTP checks passed.\n";

/** Sends cookie-preserving requests against a separately started test server. */
function nativeAuthRequest($curl, string $base, string $method, string $path, array $input = [], string $csrf = ''): array
{
    curl_setopt_array($curl, [
        CURLOPT_URL => $base . '/api/v1/auth' . $path, CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_POSTFIELDS => $method === 'POST' ? json_encode($input, JSON_THROW_ON_ERROR) : null,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrf],
    ]);
    $response = curl_exec($curl);
    authCheck($response !== false, 'HTTP request failed: ' . curl_error($curl));
    authCheck(curl_getinfo($curl, CURLINFO_RESPONSE_CODE) === 200, 'HTTP auth request failed: ' . $path);

    return json_decode($response, true, 512, JSON_THROW_ON_ERROR);
}
