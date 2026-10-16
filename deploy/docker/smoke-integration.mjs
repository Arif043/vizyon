import assert from 'node:assert/strict';

const origin = 'https://host.docker.internal:8443';
const health = await fetch(`${origin}/health`, { signal: AbortSignal.timeout(5000) });
assert.equal(health.status, 200);
assert.equal((await health.json()).data.status, 'ok');

const api = await fetch(`${origin}/api/v1/integration/blogs`, {
    headers: { Authorization: 'Bearer invalid' },
    redirect: 'error',
    signal: AbortSignal.timeout(5000),
});
assert.equal(api.status, 401);
assert.equal((await api.json()).error.code, 'invalid_api_token');
console.log('Verified: cross-network HTTPS, CA/hostname validation, health 200 and Bearer API 401.');
