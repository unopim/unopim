# 🔼 UPGRADE GUIDE

Scheme-relative embedded media URLs in rich text are normalized to HTTPS when rendered or saved. Media hosts must support HTTPS. Use explicit HTTP or HTTPS links for external navigation.

> This guide upgrades an existing UnoPim installation to the current release
> without downtime you did not plan for and without losing data.
>
> Read the [CHANGELOG](CHANGELOG.md) and the
> [release notes](https://github.com/unopim/unopim/releases) before you start.
> This is a major release: it changes the PHP requirement, invalidates existing
> API tokens, and runs migrations that cannot be reversed.

- [Before you start](#before-you-start)
- [How the upgrade works](#how-the-upgrade-works)
- [Track A — release archive](#track-a)
- [Track B — Git checkout](#track-b)
- [Track C — Docker](#track-c)
- [After the upgrade](#after-the-upgrade)
- [Rollback](#rollback)
- [How long will it take?](#how-long)
- [Command reference](#command-reference)
- [Where this is going](#roadmap)

---

<a name="before-you-start"></a>
## ⚠️ Before you start

Each of these needs a decision or an action **before** you book downtime.

<a name="classify-custom-admin-routes"></a>
### Custom admin routes must be classified

A route behind the `admin` middleware that no ACL entry names was open to every signed-in user. It now returns 403 to every role without full access. If an extension or customisation adds admin routes, give each one either an entry in its `acl.php` (or `also_authorizes`), or an entry in the `route_access` config:

```php
// In the package's service provider register()
$this->mergeConfigFrom(__DIR__.'/../Config/route-access.php', 'route_access');

// Config/route-access.php
return [
    'acme.widget.options' => ['catalog.products', 'catalog.products.edit'],
    'acme.widget.ping'    => '*',
];
```

`*` opens a route to every signed-in user; a list opens it to a role holding any one of those permissions. Routes without a name cannot be listed, so name them.

### PHP 8.4.1 is required

The release does not run on PHP 8.3. Upgrade PHP on the server first, or the
upgrade will refuse to start.

```bash
php -v
```

### Every API client must re-authenticate

Earlier releases shipped a shared OAuth signing key pair. They are no longer
distributed — each installation now generates its own. Replacing the old pair
invalidates every existing access and refresh token.

Plan for this: after the upgrade, every integration must obtain new tokens.
Integrations are also migrated to dedicated robot users, and their credentials
are revealed once in the admin panel.

This is the last upgrade that invalidates tokens. The key pair now lives in
`storage/app/private/oauth` instead of the application source tree, so it is no
longer destroyed when the code is replaced. On Docker that means the volume
keeps it across image upgrades; on a release-archive install it survives
swapping the release directory.

A file-based install that upgrades in place keeps its existing pair — the
upgrade command copies it to the new location. If you upgrade by hand and skip
`unopim:upgrade`, the old pair is still read from where it has always been, so
the API keeps working until you run the command. A container upgrade cannot do
either: the old image layer holding the keys is gone before the upgrade runs,
so a new pair is generated and clients re-authenticate once.

The pair is created by `php artisan unopim:passport:keys`, which
`unopim:install` and `unopim:upgrade` both run. It never overwrites existing
keys. Set `UNOPIM_OAUTH_KEY_PATH` to relocate it, or supply
`PASSPORT_PRIVATE_KEY` and `PASSPORT_PUBLIC_KEY` to load the keys from your
secret manager instead of from disk.

### Extensions and custom code

If you maintain custom packages or theme overrides, check them against the
BC Breaks section of the [CHANGELOG](CHANGELOG.md#bc-breaks). The ones that
most often bite:

| Change | What breaks |
|---|---|
| Laravel 12 → 13, Symfony 8 | Overridden method signatures, middleware references, service providers |
| Admin URL changes | Hardcoded links to `catalog/families/*`, `catalog/attributegroups/*`, `settings/data-transfer/*`, `integrations/api-keys/*` |
| AJAX navigation and the global save bar | Browser tests and extensions that assume full-page reloads or old DOM IDs |
| Variant value storage | Extensions reading `products.values` directly must use `Product::resolvedValues()` |
| Removed classes and services | `Webkul\FPC`, `spatie/laravel-responsecache`, `ThemeCustomizationRepository`, old webhook settings classes |
| Prefixed index names | With a `DB_PREFIX` set and `prefix_indexes` on, an explicit index, unique or foreign key name gets the table prefix on fresh installs (`products_type_status_idx` becomes `3X_products_type_status_idx`). Installs that ran a migration before keep the old name. Check names with `PrefixedIndexNameBlueprint::indexExists()` and drop them through the Blueprint `drop*` methods instead of `Schema::hasIndex()`, raw `DROP INDEX` or `information_schema` lookups on a literal name. Names that already start with the prefix are left as they are. |
| Unattended reinstall without a table prefix | `unopim:install` with an empty `DB_PREFIX` lists every table no other install claims and, without a terminal, now stops instead of dropping them. Scripts that reinstall over an existing unprefixed database must pass `--force`. Installs into an empty database are not affected. |
| Menu parents with no visible child | A parent menu item now disappears when the platform module gate removed all of its children, even if it has its own route. Parents whose children were only hidden by role permissions stay as before. |
| Platform module tags on Magic AI tools | Tools registered in `ai-agent.tools` without a `module` key are always offered. Product, category and family tools in core are tagged `'module' => 'pim'` and are hidden while PIM is switched off; tag your own product tools the same way. |
| Platform module route gating | `platform_modules.<module>.route_prefixes` and ACL routes only gate named routes. Name every route your package wants hidden with its module. |
| Dropdown alignment in RTL | `x-admin::dropdown` now mirrors `position` itself when the admin page is right-to-left, for both inline and teleported panels. A plugin that picks `bottom-left` or `bottom-right` (or `top-*`) from the locale direction gets flipped twice and opens outward. Pass the LTR position and drop the direction check. |
| Config uploads at undeclared fields | Saving configuration or System Settings now answers 422 when a file arrives at a config code not declared `'type' => 'file'` or `'type' => 'image'`, and nothing is stored. A package whose `blade` or custom field uploads a file must declare that field as `file` or `image`. |
| Custom data grids | A grid that filters by `productIds` must override `supportsProductIdScope()` to return `true`. Sorting only accepts columns marked sortable; any other column falls back to the grid's default sort. Page size is capped at `max(DataGrid::PER_PAGE_OPTIONS)` (50). Saving a product grid view with a `perPage` above 50 now returns 422. |
| Product save events in the REST API | `POST` to `products` and `configurable-products`, and `PUT` and `PATCH` to `products` and `configurable-products`, now save the product, its variants and its values as one unit, and a variant SKU that is already taken is rejected with a 422 before anything is saved. A save that fails part way saves nothing, and `catalog.product.create.after` / `catalog.product.update.after` fire only after the whole save has committed, never for a rejected one. A listener that expected the event before the values were saved now sees the saved values. The completeness and AI embedding jobs for a product saved inside a transaction are queued after that transaction commits. `catalog.product.create.before`, `catalog.product.update.before` and product model observers that do not implement `ShouldHandleEventsAfterCommit` now run inside that transaction: their database writes roll back with a failed save, so keep outbound calls in an `.after` listener. |
| Variant create scope in the REST API | `POST /products` with a `parent`, and `POST /configurable-products` with `type: variant_group`, add a child to an existing product, so the API key now needs `api.catalog.products.edit` as well as `api.catalog.products.create`; a create-only key gets 403 and nothing is saved. A `POST /products` without `parent` still needs only the create permission. |
| Agentic PIM settings permission | The Agentic PIM settings group on the Magic AI settings page is owned by the new `ai-agent.general.agentic-pim` permission. The upgrade grants it to every custom role holding `ai-agent.general`, so nothing changes until you remove it from roles that should not write the custom instructions every admin's AI agent follows. A role without it still opens the page and saves the other groups; the Agentic PIM group is hidden and a direct save returns 403. A settings page now hides the groups whose own `acl` the admin lacks and returns 403 only when none is left. |
| AI agent product delete confirmation | `delete_products` no longer accepts `confirmed`. Its first call deletes nothing and returns `awaiting_confirmation` with the SKUs; the products are deleted only when the same admin asks again for the same SKUs in a later message of the same conversation that answers yes. This applies in every approval mode. Extensions that call the tool directly must run that second turn. Destructive tools of your own can use `Webkul\AiAgent\Chat\ToolConfirmation` the same way. |
| Import sources in parallel validation | A custom source extending `AbstractSource` that reads from a file handle must override `reopen()` to open its own handle. Otherwise forked validation workers share one read offset and can validate each other's rows; the import process only re-validates a worker's slice when that worker runs out of rows early. The product importer's `sequentialValidateRows()`, `parallelValidateRows()` and `createBatchesFromValidRows()` now type `$source` as `AbstractSource`. |
| Repository cache invalidation | Repositories extending `Webkul\Core\Eloquent\Repository` no longer record their cache keys in prettus' `repository-cache-keys.json`, so looping over `CacheKeys::getKeys()` clears nothing. Call `refreshCacheGeneration()` on the repository instead. Writes that bypass the repository (`$model->save()`, `DB::table()`) still do not clear its cache; go through the repository or fire its `RepositoryEntity*` event. |

### Take a backup you have restored before

The upgrade writes and verifies its own database dump, and refuses to continue
if it cannot. That is a safety net, not a backup strategy. Keep your own copy
of the database and the `storage/` directory somewhere off the server.

---

<a name="how-the-upgrade-works"></a>
## How the upgrade works

The new release is installed **beside** the current one, not on top of it:

```
/var/www/unopim/
├── releases/2.1.6/     ← keeps running while you prepare
├── releases/3.1.3/     ← the new release
└── current -> releases/3.1.3
```

Your web server document root points at `current/public`. Cutover is a symlink
move. Rollback is a symlink move back.

This matters. Overwriting files in place leaves deleted files behind, destroys
your `config/` and `composer.json` edits, and puts live traffic on a
half-swapped application. None of that can happen when the new release is a
separate directory.

`php artisan unopim:upgrade` then does the rest. It runs in five phases, and
**the first three change nothing**:

| Phase | What it does |
|---|---|
| 1. Preflight | PHP version, extensions, database, installed release, pending migrations, running jobs, writable paths, disk space. Any failure stops here — your site is still up and untouched. |
| 2. Drift | Lists the `.env` keys, config files and Composer requirements you must merge by hand. It never edits them. |
| 3. Sizing | Counts the rows that will be migrated, names the irreversible migrations, and estimates the maintenance window. |
| 4. Migration | Verified database dump → maintenance mode → `migrate --force` → caches cleared → workers restarted. |
| 5. Verification | Confirms the data migrations actually landed. On failure the site stays in maintenance mode and a restore recipe is printed. |

Run phases 1–3 as often as you like, days in advance, with `--dry-run`.

---

<a name="track-a"></a>
## 📦 Track A — release archive

### 1. Prepare the directory layout

If you are not already using a `releases/` + `current` layout, create it once:

```bash
cd /var/www/unopim

mkdir -p releases
mv your-existing-installation releases/2.1.6
ln -s releases/2.1.6 current
```

Point your web server at `/var/www/unopim/current/public` and reload it. Nothing
has changed yet — the same code is serving from a new path.

### 2. Extract the new release

```bash
cd /var/www/unopim/releases

curl -fL -o unopim.zip https://github.com/unopim/unopim/archive/refs/tags/v3.1.3.zip
unzip -q unopim.zip
mv unopim-3.1.3 3.1.3
rm unopim.zip
```

### 3. Bring over your environment and files

```bash
cd /var/www/unopim/releases/3.1.3

cp ../2.1.6/.env .env
cp -a ../2.1.6/storage/app/. storage/app/
```

Do **not** copy `config/`, `composer.json`, `vendor/`, or
`storage/framework/`. Phase 2 tells you exactly what to merge from the old
`config/` and `composer.json`.

### 4. Install dependencies

```bash
composer install --no-dev --optimize-autoloader
```

### 5. Check before you commit to anything

```bash
php artisan unopim:upgrade --dry-run --from=/var/www/unopim/releases/2.1.6
```

Read all three phases. Fix any preflight failure, merge what phase 2 lists, and
use the phase 3 estimate to book your maintenance window.

### 6. Run the upgrade

```bash
php artisan unopim:upgrade --from=/var/www/unopim/releases/2.1.6
```

Stop your queue workers first if they are managed outside Supervisor. The
command aborts on its own if a tracked import or export job is still running.

### 7. Cut over

```bash
cd /var/www/unopim
ln -sfn releases/3.1.3 current

sudo systemctl reload php8.4-fpm
sudo systemctl reload nginx        # or: sudo systemctl reload apache2
sudo supervisorctl restart unopim-worker
```

---

<a name="track-b"></a>
## 🌿 Track B — Git checkout

Same model, using a worktree instead of an archive. Useful when you carry local
commits.

```bash
cd /var/www/unopim/releases/2.1.6

git fetch --tags
git worktree add ../3.1.3 v3.1.3
```

Then continue from **Track A step 3**. Your local commits stay on their branch;
merge or rebase them onto the tag in the new worktree before running the
upgrade, and let phase 2 confirm nothing was left behind.

---

<a name="track-c"></a>
## 🐳 Track C — Docker

Containers are already side-by-side: a new image tag *is* a new release. There
is no file copying, and the archive instructions above do not apply.

### 1. Note the compose layout change

`compose.yaml` now runs UnoPim from the published images and needs no `.env`.
The stack that builds from a checkout moved to `compose.dev.yaml`
(`compose.dev.apache.yaml` for Apache, `compose.mysql.yaml` for MySQL on the
image stack). `docker-compose.yml` and `docker-compose.hub.yml` remain as thin
includes.

A bare `docker compose up` in a clone now resolves the **image** stack rather
than building. If you were building from a checkout, switch explicitly:

```bash
docker compose -f compose.dev.yaml up -d
```

### 2. MySQL installations must stay on MySQL

New Docker environments default to PostgreSQL. Changing the profile does not
migrate your data. Keep your existing `COMPOSE_PROFILES`, `DB_CONNECTION`,
`DB_HOST` and `DB_PORT` values exactly as they are.

### 3. Pull and upgrade

```bash
docker compose pull

docker compose run --rm app php artisan unopim:upgrade --dry-run
docker compose run --rm app php artisan unopim:upgrade

docker compose up -d
```

The database lives in a volume, so it survives the image swap. Rollback is
re-pinning the previous image tag and restoring the database dump.

---

<a name="after-the-upgrade"></a>
## ✅ After the upgrade

### Rebuild the Elasticsearch indexes

The upgrade deliberately does **not** reindex: on a large catalog it runs far
longer than the migration itself, and search falls back to the database in the
meantime rather than failing. Run it once the site is back up:

```bash
php artisan unopim:elastic:clear
php artisan unopim:category:index
php artisan unopim:product:index
```

For a small catalog you can fold it into the upgrade with `--with-reindex`.

### Move job-tracker files off the public disk

Export and import job trackers write to the private disk now; downloads fall
back to the public disk only so files a pre-upgrade job already wrote there
keep working. Nothing forces that move — it stays web-reachable under
`public/storage` until you run it:

```bash
php artisan unopim:data-transfer:migrate-tracked-files           # lists what would move
php artisan unopim:data-transfer:migrate-tracked-files --move     # moves it
```

It is not part of `unopim:upgrade` on purpose: it touches arbitrary files the
upgrade otherwise never writes to, so review the list once before moving
anything.

### Merge what phase 2 reported

Re-apply your `config/` changes and re-add your own Composer requirements.
Add the new `.env` keys — they fall back to defaults, but you should set them
deliberately:

| Key | Why it matters |
|---|---|
| `CORS_ALLOWED_ORIGINS`, `CORS_ALLOWED_METHODS` | Defaults to `*`. Restrict it in production. |
| `REST_API_RATE_LIMIT` | Requests per minute against the REST API. |
| `NOTIFICATIONS_ENABLED` | Turns the notification system on. |
| `MICROSOFT_SSO_*` | Only needed if you enable Microsoft SSO. |

Remove `RESPONSE_CACHE_ENABLED`. It no longer has any effect.

### Passport API changes

- Redact now needs its own **Redact** permission. The upgrade does not grant it
  automatically, so existing **Withdraw** permissions remain unchanged and integrations
  with **Withdraw** can no longer redact. Redacting is irreversible, and granting
  **Redact** requires a full-access admin role.
- Reinstate now needs **Withdraw** instead of **Publish**, as in the admin panel. An
  integration that only has **Publish** can no longer reinstate; tick **Withdraw** for it.
- Publish now returns 422 instead of 202 for the same requests the admin refuses, and
  `locale_ids` must be distinct locales of the given `channel_id`.

### Integration API key permissions

- Creating, updating, or regenerating credentials for an API key now requires the acting
  admin role to hold every admin permission behind the key's current and requested
  scopes. Shared measurement read (`api.catalog.measurements`) requires
  `catalog.measurements.families` and `catalog.attributes.edit`; shared measurement
  `create` requires the family create, unit create, and `catalog.attributes.edit`
  permissions; shared measurement `edit` requires the family edit, unit
  create/edit/delete, and `catalog.attributes.edit` permissions; shared attribute and
  category field option `create`/`delete` scopes also require the parent `edit`
  permission.

If you are upgrading from an earlier 3.1.x release, follow the [3.1.4 patch upgrade instructions](https://github.com/unopim/unopim/blob/1bcbf14c9/UPGRADE.md#upgrading-to-314), including the cleanup of old AI exports.

### Admin sign-in, sessions and import profiles

- Admin logout now invalidates the session and rotates the CSRF token. Scripts or
  clients that reuse the old token after logout must sign in again before posting.
- Admin sessions are bound to the password hash they signed in with. Changing or
  resetting an admin's password signs out that admin's other sessions; existing
  sessions record the hash on their next request and stay signed in.
- Post-login, forgot-password and password-reset redirects accept a remembered URL
  only when it is a GET route behind the `admin` middleware on the same scheme, host
  and port as `APP_URL` (including its base path). Other `url.intended` values are
  dropped and the admin lands on their first allowed menu page. A successful password
  reset signs an active admin in and redirects them to a permitted admin page; if the
  account remains signed out, the browser returns to the sign-in page.
- Forgot-password sends the reset mail after the response and gives the same generic
  answer for every email. A transport failure is logged instead of showing a warning
  flash; tests or custom code expecting the old warning must check the log instead.
- Saving an import profile for roles or users now requires a full-access admin role.
  A limited admin can still save other import profiles, but is refused with the
  standard unauthorized message when a profile is, or is changed to or from, roles
  or users.

### Re-cache configuration and routes

The upgrade runs `optimize:clear` and does not re-cache, so the new release
starts from source. If your deployment relies on cached config, rebuild it after
cutover:

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

### Clean up misplaced category values

Category values must sit in the section that matches the field's
`value_per_locale` setting: `common` or `locale_specific`. Earlier releases also
stored values sent under the wrong one. The API still returns those values, so
sending a fetched category back with `PUT` now fails with a 422. Updates merge
into what is stored, so they cannot remove such a value either.

List the affected categories in `php artisan tinker`:

```php
$fix = false;
$perLocale = \Webkul\Category\Models\CategoryFieldProxy::modelClass()::query()->pluck('value_per_locale', 'code');

\Webkul\Category\Models\CategoryProxy::modelClass()::query()->lazyById()->each(function ($category) use ($perLocale, $fix): void {
    $data = $category->additional_data ?? [];
    $misplaced = array_filter(array_keys($data['common'] ?? []), fn ($code) => (bool) $perLocale->get($code));

    foreach ($misplaced as $code) {
        dump([$category->code, "common.{$code}", $data['common'][$code]]);
        unset($data['common'][$code]);
    }

    foreach ($data['locale_specific'] ?? [] as $locale => $values) {
        foreach (array_keys((array) $values) as $code) {
            if ($perLocale->has($code) && ! $perLocale->get($code)) {
                dump([$category->code, "locale_specific.{$locale}.{$code}", $values[$code]]);
                unset($data['locale_specific'][$locale][$code]);
            }
        }
    }

    if ($fix && $data !== ($category->additional_data ?? [])) {
        $category->additional_data = $data;
        $category->save();
    }
});
```

Re-enter any value you want to keep on the category's edit page, then run it
again with `$fix = true` to remove the misplaced copies.

### Reissue API credentials

Every integration now belongs to a robot user. Open each one in the admin panel,
reveal or regenerate its credentials, and update your clients. Existing tokens
stopped working the moment the new signing keys were generated.

### Smoke test

- Log in to the admin panel
- Open a product with variants and save it
- Open the category tree
- Run a product search with and without Elasticsearch
- Run one small import and one export
- Call one REST endpoint with freshly issued credentials

---

<a name="rollback"></a>
## ↩️ Rollback

Because the previous release was never modified, rolling back the application is
one command:

```bash
cd /var/www/unopim
ln -sfn releases/2.1.6 current
sudo systemctl reload php8.4-fpm && sudo systemctl reload nginx
```

The database is the part that needs care. The migrations in this release rewrite
data and **cannot be reversed** — `migrate:rollback` will not restore it.
Restore the dump the upgrade wrote:

```bash
# MySQL
mysql -u your_db_user -p your_db_name < storage/app/upgrade-backups/<dump>.sql

# PostgreSQL
psql -U your_db_user -d your_db_name -f storage/app/upgrade-backups/<dump>.sql
```

Then bring the old release out of maintenance mode:

```bash
cd /var/www/unopim/releases/2.1.6
php artisan up
```

---

<a name="how-long"></a>
## ⏱️ How long will it take?

`--dry-run` gives you a figure for your own data. As a planning guide:

| Catalog size | Migration window | Elasticsearch reindex |
|---|---|---|
| Under 100k products | 5–15 minutes | Minutes, can run inline |
| 100k – 1M products | 20–60 minutes | 30 minutes to a few hours, after cutover |
| Over 1M products | 1–3 hours | Several hours, after cutover |

The migration adds indexes to `products` and `product_completeness`, which holds
long locks on large tables, and backfills product associations row by row. Both
scale with catalog size. The Elasticsearch reindex runs *after* the site is back
up and does not extend your downtime.

---

<a name="command-reference"></a>
## 🛠️ Command reference

```bash
php artisan unopim:upgrade [options]
```

| Option | Effect |
|---|---|
| `--from=PATH` | Path to the previous release directory. Enables the full drift report — without it, config files and Composer requirements cannot be compared. |
| `--dry-run` | Runs phases 1–3 and stops. Changes nothing. |
| `--with-reindex` | Rebuilds Elasticsearch indexes inline. Ignored on catalogs above the configured product limit. |
| `--skip-backup` | Skips the database dump. Only for installations backed up by infrastructure — you lose the automatic restore point. |
| `--force` | Continues when the installed release is older than the supported floor. Untested territory; take a backup you trust. |

Thresholds — the supported version floor, sizing throughputs, required
extensions, the inline reindex limit — live in `config/upgrade.php` and can be
tuned per installation.

```bash
php artisan unopim:data-transfer:migrate-tracked-files [--move]
```

Lists job-tracker files still on the public disk; add `--move` to move them to
the private disk. See [After the upgrade](#after-the-upgrade).

---

<a name="roadmap"></a>
## 🧭 Where this is going

UnoPim currently ships its packages inside the application repository, which is
why upgrading means replacing a directory. The direction of travel is to publish
`packages/Webkul/*` as versioned Composer packages so the application becomes a
thin skeleton and upgrades become `composer update`.

That is a repository restructure, not a release note, and it is not part of this
release. The side-by-side layout above is the model either way: when the split
lands, only steps 2 to 4 get shorter.
