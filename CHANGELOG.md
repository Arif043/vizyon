# Changelog

## Unreleased

## 2.3.0

- Expired or revoked dashboard sessions redirect directly to sign-in across all areas, clear sensitive dialogs and cannot be blocked by unsaved-change prompts; permission and connection errors remain distinct.
- All signed-in users can change their own password with current-password verification; administrators can reset any user's password from the account list.
- Password changes atomically revoke other sessions and API tokens, preserve only the initiating browser session with rotated session/CSRF credentials, and enforce account-based attempt limits.
- Shared responsive password dialogs provide visibility toggles, field errors, explicit retry and sensitive-value cleanup on close/logout; no schema migration is required.
- The image editor uses patched Zod 4.6.7 through a pinned dependency override while retaining Jimp 1.6.1; the browser worker is rebuilt and regression tests cover early rejection of oversized arrays and image-plugin compatibility.
- Starter now requires `^2.3.0` and is checked against the full current release version.

Compatible with 2.2.1; no additional database migration is required. Republish CMS assets after updating.

## 2.2.1

- Configured text fields support `minLength`/`maxLength` up to 500,000 Unicode characters; the default remains 10,000 and smaller configured limits are unchanged.
- Content JSON payload limits increase to 8 MiB so long Unicode text can be saved in sections, metadata, custom general content, blog elements and popup campaigns.
- Boundary, generated form, HTTP/public-read and MariaDB persistence checks cover long text; no additional database migration is required.
- Large text deployments require an adequate database packet limit (`max_allowed_packet` at least 64 MiB); the CI fixture and hosting documentation include this prerequisite.

## 2.2.0

- General SEO preview/logo fields reuse the compact content image picker and shared thumbnails, showing selected/saved state instead of an empty native filename after saving.
- Pending SEO images survive failed saves and dialog dismissal; previews switch to the saved asset only after success.
- Starter requires `^2.2`; installation and update instructions match the new release.

Compatible with 2.1.x; no additional database migration is required. Republish CMS assets after updating.

## 2.1.0

- Public `Vizyon\Api\Content` convenience methods for typed values, nested/repeated containers and responsive images/videos.
- Website templates receive `$content` and `$postContent` views without additional database reads; the existing array API remains unchanged.
- Starter requires `^2.1` and documents the convenience API, custom general content and website-specific fallbacks.
- Installation checks exercise the convenience API and automatic template variables from the actual release archive.
- Dashboard branding shows the installed core version, including on mobile and without an API request.

Compatible with 2.0.x; no additional database migration is required.

## 2.0.0

Breaking change: saves now apply directly to the public website. Integrations
must not treat save/create endpoints as private draft storage. Existing 1.x
installations must explicitly opt into `^2.0`; see [the upgrade guide](docs/DIRECT-SAVE.md).

- Saving page metadata, sections, posts and campaigns applies changes directly; no separate draft workflow.
- Required fields are checked on save; legacy unsaved/publication differences are not bulk-published.
- Media pickers use explicit add/replace actions and show compact saved/local image previews with retry feedback.
- Replaced media is removed after successful saves; public HTML revalidates by default.
- Existing tables, published snapshots and visibility endpoints remain compatible.

## 1.0.0

First stable release, distributed as a private Composer archive.

- Two-step first-administrator setup with language, timezone and display formats.
- Compact general settings, consistent dialog actions and responsive dashboard navigation.
- Locally bundled Quill and Jimp editors; compiled and minified CSS using Lightning CSS.
- Published CMS assets revalidate independently of public website caching.
- Removed local Docker deployment environments; CI retains native MariaDB integration checks.

## 0.1.0-rc.1

First release candidate for controlled website deployments.

- Configuration-driven general content, pages and nested elements with responsive media.
- Explicit, locale-specific page, blog and popup publication snapshots.
- Groups, moderated comments, token-based integration API, SEO and consent-based statistics.
- Project-local `.env` loading for HTTP, workers and CLI; process variables take precedence.
- Operator-only administrator password recovery with session and API-token revocation.
- Additive migration `Version20261031090000`; existing page drafts remain unpublished.
- Repeatable release checks, upgrade/restore fixtures and a private Composer archive.

Before updating, back up the database, configuration and complete private `var/`
directory. Run migrations before routing traffic to the new application. See
[the release runbook](docs/RELEASE.md) for deployment and restore instructions.
