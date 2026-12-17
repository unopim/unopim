# UnoPim threat model

## What this project does and where untrusted input enters

UnoPim is an open-source Product Information Management (PIM) system built on
Laravel 13 / PHP 8.4. Its first-party code is the set of Concord modules in
`packages/Webkul/*`. Merchants run it self-hosted, often exposed to the
Internet, and many admin users with different roles share one install.

Trusted: the server operator, `.env`/config files, code in installed packages,
and the super-admin (role permission type `all`) for actions that are
intentionally available to them (for example installing configuration).

Untrusted:
- Unauthenticated visitors: `admin/login`, `admin/forget-password`,
  `admin/reset-password/{token}`, `admin/avatar/u/{hash}`, the `install/*`
  routes (must be refused once installation is complete, see
  `Installer/src/Http/Middleware/CanInstall.php`), the public GS1 Digital Link
  resolver `/01/{gtin}` registered by `Publication` (product passport pages),
  and the Passport `oauth/*` endpoints.
- Authenticated admin users with a *custom role* (ACL in
  `packages/Webkul/Admin/src/Config/acl.php` and `AdminApi/src/Config/api-acl.php`).
  Any route reachable without the permission its ACL key implies is a bug.
- REST API clients (`/api/v1/rest/*`, Laravel Passport) limited by their
  integration's API permissions.
- File content: CSV/XLSX/ZIP import files (`DataTransfer`), media and asset
  uploads, images resized by `Core/src/ImageCache`, product data entered by any editor.
- Outbound URLs that users configure: webhooks (`Webhook`), AI providers
  (`MagicAI`, `AiAgent`), all validated by
  `SafeWebhookUrl`.
- Stored content rendered later in the admin UI (attribute labels, product
  values, WYSIWYG fields, notification text, history entries).

## Components that matter most

- Authorization: ACL checks on every admin and API route, mass actions,
  datagrid exports and quick exports, and record-level access in controllers
  and repositories (`packages/Webkul/*/src/Http`).
- `DataTransfer`: import/export job configuration, file parsing, ZIP media
  extraction (`Admin/.../DataTransfer/ImportController.php`), queued job execution.
- Uploads and media: file type validation, path traversal, served
  storage paths, SVG/HTML upload leading to stored XSS.
- SSRF: webhooks, AI provider and AI agent base URLs, and
  bypasses of `SafeWebhookUrl` (redirects, DNS rebinding, IPv6/decimal hosts,
  metadata endpoints).
- Injection: raw SQL in datagrids, filters, sorting and search parameters
  (`DataGrid`, `Product` filters), Blade/Vue template injection, CSV formula
  injection in exports.
- Mass assignment and IDOR through FormRequest/repository `create`/`update`.
- AI agent tools (`AiAgent`): prompt-driven actions must not exceed the
  calling user's permissions.

Less important: the `Installer` web flow before installation is complete
(the operator is setting up the server), and demo data seeders.

## How to exercise it

- Start the database first: `start-db` (MariaDB on 127.0.0.1, database
  `unopim`, user/password `unopim`). The schema is already installed with demo
  data; Elasticsearch is disabled.
- Tests: `vendor/bin/pest --testsuite "<name>"` (suites are listed in
  `phpunit.xml`, e.g. "Admin Feature Test", "Api Feature Test",
  "DataTransfer Unit Test"). Admin feature tests show how to log in and hit
  routes as users with limited roles.
- App: `php artisan serve --host=127.0.0.1 --port=8000`. The demo data
  includes five users with limited custom roles (`catalog.manager@`,
  `content@`, `merchandiser@`, `compliance@`, `integration@example.com`,
  password `demo1234`), useful for testing ACL boundaries. Create a
  full-access administrator with `php artisan unopim:user:create --admin
  --name=Scanner --email=scanner-admin@example.com --password=admin123
  --ui_locale=en_US --timezone=UTC -n`; without `--admin` the same command
  creates a user with a limited custom role.
- A Pest feature test that logs in as a user with a limited role and sends a
  request with `$this->get()`/`$this->post()`/`$this->json()` is the preferred
  reproducer.
- Tests do not prove CSRF, session or queue findings. Laravel skips CSRF
  checks while unit tests run, and `phpunit.xml` forces the `array` session
  driver and the `sync` queue. Confirm those against `php artisan serve` with
  real HTTP requests (for CSRF, a request without the `_token` field or
  `X-CSRF-TOKEN` header).
- Run one test suite at a time. Tests that call external services (AI
  providers, webhook targets, Elasticsearch) fail in the offline container;
  those failures are expected. The SSRF guard
  `packages/Webkul/Webhook/src/Validators/SafeWebhookUrl.php` (also used by
  MagicAI and AiAgent) resolves hostnames through DNS, so about nine tests in
  "Admin Feature Test" (`Feature/MagicAI`, `Feature/MagicAi`,
  `Feature/Webhook/WebhookQuickCreateTest.php`) get a 422 offline; they pass
  with network access.

## How we rate severity

- Critical: unauthenticated RCE, SQL injection, or authentication bypass;
  authenticated RCE reachable by a non-super-admin role.
- High: authenticated SQL injection; ACL bypass that lets a restricted role
  read or modify data or settings it lacks permission for; SSRF that returns
  responses from internal services or cloud metadata; arbitrary file
  read/write or path traversal; stored XSS that any editor can plant and an
  admin will execute; CSV/formula injection in exports.
- Medium: stored XSS needing an unusual permission or interaction; reflected
  XSS; CSRF on a state-changing route; blind SSRF; IDOR limited to
  non-sensitive data; DoS from a single authenticated request.
- Low: information disclosure of non-sensitive metadata, missing hardening
  headers, user enumeration.
- Issues that only a super-admin can trigger against their own install are
  low unless they cross a trust boundary (e.g. RCE from a setting meant to be
  data only).

## Past issues (look for regressions and siblings)

Published advisories (listed in `SECURITY.md`): RCE through arbitrary file
upload (critical), broken access control (high), stored XSS via SVG sanitizer
bypass (high), CSV injection in quick export (high), CSRF on product edit
(medium), stored XSS in user creation (low).

## Anything to leave alone

- Vulnerabilities solely in Composer/npm dependencies; report only if
  UnoPim's own use of the dependency makes it exploitable.
- `vendor/`, `node_modules/`, and built frontend assets in
  `public/themes/*/build` (generated files).
- `tests/`, `packages/Webkul/*/tests`, and `packages/Webkul/DebugBar` (built on a
  dev-only dependency that production installs do not ship), and output that only appears when
  `APP_DEBUG=true`.
- Artisan commands and their arguments: only operators run them.
- Test fixtures, factories, sample import files and `.env.example` values.
- Missing rate limiting on its own, and self-XSS.
