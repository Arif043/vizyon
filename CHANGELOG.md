# Changelog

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
