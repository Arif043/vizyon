#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/../.."
certificate="${1:-var/docker-certs/root.crt}"
origin="${2:-https://localhost:8443}"
test_directory="$(mktemp -d -t vizyon-docker-smoke)"
trap 'rm -f "$test_directory/headers" "$test_directory/body"; rmdir "$test_directory"' EXIT

fetch() {
    curl --silent --show-error --cacert "$certificate" \
        --dump-header "$test_directory/headers" --output "$test_directory/body" "$@"
}

docker compose --env-file deploy/docker/.env -f deploy/docker/compose.yaml exec -T app \
    curl --silent --show-error --dump-header - --output /dev/null \
    --header 'Host: app.vizyon-test.orb.local' \
    'http://127.0.0.1/admin/register?source=backend' > "$test_directory/headers"
rg -q '^HTTP/.* 308' "$test_directory/headers"
rg -qi '^Location: https://localhost:8443/admin/register\?source=backend' "$test_directory/headers"
if rg -qi '^Set-Cookie:' "$test_directory/headers"; then
    echo 'Backend redirect must not create an insecure session.' >&2
    exit 1
fi

fetch --fail "$origin/health"
php -r '$data=json_decode(file_get_contents($argv[1]),true); if (($data["data"]["status"]??null)!=="ok") exit(1);' "$test_directory/body"
fetch --fail "$origin/admin/login"
rg -qi '^Cache-Control: no-store' "$test_directory/headers"
rg -q '<meta name="robots" content="noindex, nofollow">' "$test_directory/body"
fetch --fail "$origin/api/v1/auth/session"
rg -qi '^Set-Cookie:.*; secure' "$test_directory/headers"
rg -qi '^Set-Cookie:.*; HttpOnly' "$test_directory/headers"
php -r '$data=json_decode(file_get_contents($argv[1]),true); if (!is_string($data["data"]["csrfToken"]??null)) exit(1);' "$test_directory/body"
fetch --header 'Authorization: Bearer invalid' "$origin/api/v1/integration/blogs"
php -r '$data=json_decode(file_get_contents($argv[1]),true); if (($data["error"]["code"]??null)!=="invalid_api_token") exit(1);' "$test_directory/body"
fetch --fail "$origin/assets/vizyon/images/vizyon-logo.svg"
rg -q '<svg' "$test_directory/body"
for asset in public/assets/vendor/quill/quill.js public/assets/vendor/quill/quill.core.css public/assets/vendor/jimp/editor-worker.js public/assets/css/api-tokens.css; do
    fetch --fail "$origin/assets/vizyon/${asset#public/assets/}"
    cmp "$asset" "$test_directory/body"
done
fetch "$origin/.env"
rg -q '^HTTP/.* 403' "$test_directory/headers"
echo 'Verified: backend HTTPS redirect, trusted HTTPS, application health, CMS no-store/noindex, secure cookies, Bearer HTTPS recognition, Quill/Jimp assets and hidden-file protection.'
