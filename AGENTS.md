# Repository Guidelines

## Project Structure & Module Organization

This repository is currently empty. Use PHP 8.x, Slim, Doctrine ORM, and strict MVC when adding the application. Do not introduce Symfony or Laravel components.

Organize new code as follows:

- `src/Model/`: Doctrine entities, repositories, and immutable value objects.
- `src/Controller/`: HTTP input validation and response handling.
- `src/Service/`: business logic and transaction coordination.
- `templates/`: view templates; `public/`: the front controller and CSS/JavaScript assets.
- `config/`: dependency injection, routes, and middleware configuration.
- `migrations/`: Doctrine migrations; `tests/`: automated tests.

Keep business logic out of controllers. Use Doctrine repositories and QueryBuilder for database access; reserve raw SQL for unavoidable cases.

## Build, Test, and Development Commands

No dependency manifests or runnable commands exist yet. Once bootstrapped, document exact project commands here. Expected examples are:

- `composer install`: install dependencies after `composer.json` is added.
- `php -S localhost:8080 -t public`: start local development after the front controller is added.
- `vendor/bin/phpunit`: run tests after PHPUnit is configured.

Confirm the template engine and database choice before configuring them.

## Coding Style & Naming Conventions

Use four-space indentation, `declare(strict_types=1);`, PascalCase class names, and camelCase methods and properties. Name classes by responsibility, such as `ProductController`, `ProductService`, and `ProductRepository`. Add PHPDoc to classes and public methods. Keep methods under 20 lines and files under 200 lines. Inject dependencies through constructors and register them in Slim's container.

## Testing Guidelines

No test framework or coverage threshold is configured. Prefer PHPUnit with `*Test.php` filenames. Test service behavior, repository queries, and HTTP validation; include integration tests for transactions and migrations.

## Frontend & Configuration

Consult `docs/DESIGN.md` before UI work; establish it if missing. Use central CSS variables, semantic HTML, mobile-first layouts, accessible labels, and 48-pixel touch targets. Async interfaces must expose loading, error with retry, empty, and success states. Keep JavaScript separate from templates and avoid inline styles. Never commit credentials.

## Commit & Pull Request Guidelines

No Git history establishes a convention. Use concise imperative commit subjects, for example `Add product service`. PRs should explain behavior, link relevant issues, report validation results, and include screenshots for UI changes. Describe migration and configuration requirements explicitly.
