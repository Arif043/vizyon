# Changelog

## Unreleased

- Administrators can publish and withdraw a Markdown document at `/llms.txt` from General settings. Existing installations must run the additive migration.

## 1.0.0

- Vizyon CMS manages multilingual pages, blog posts, popup campaigns, media, SEO, and website settings. Saving makes changes visible directly on the website. Editors can preview unsaved changes before saving.
- The dashboard and external clients share the blog, post, and moderation endpoints under `/api/v1/blogs` and `/api/v1/posts`. Dashboard writes use sessions and CSRF protection. External clients use bearer tokens. See [BLOG-API.md](docs/BLOG-API.md).
- Website templates read published content through `CmsReader` and the `$content` and `$postContent` views. The `$dates` formatter uses the website's date, time, and time zone settings.
- Public comments support direct publication or moderation per post. The visitor form fetches a CSRF token before submitting.
- The automatic sitemap lists indexable pages and published blog posts. The public robots.txt includes a sitemap link when available.
- Website projects can configure HTTP security headers in `config/security.php`. The Starter provides a Content Security Policy and a Permissions Policy.

See the [release runbook](docs/RELEASE.md) for installation, deployment, and restore instructions.
