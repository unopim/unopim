# Unreleased

## Security

- Category API returns 422 instead of 500 when `additional_data` or its `common` / `locale_specific` parts are not arrays, and asks for files to go through the media endpoint.
- The web installer limits database and Elasticsearch connection checks to five requests per minute per IP address combined. Installation preparation has a separate limit of five requests per minute per IP address.
- Attribute option `swatch_value` must point to a file in `attribute_option/` on the API and in the attribute option import; media delete endpoints only remove files in the object's own folder.
- Hardened the TinyMCE 6.8 editor against CVE-2024-29881, CVE-2026-47759, CVE-2026-47760, CVE-2026-47761 and CVE-2026-47762 while staying on its last MIT-licensed release. The unused media plugin is removed, unsafe embeds are converted, and content is run through DOMPurify on load and paste, removing `svg`, `math`, `object` and `embed` elements, `data-*` attributes and comments. Saved WYSIWYG content is still sanitized server-side by HTMLPurifier.
- Updated `symfony/http-foundation` to 8.1.9 for CVE-2026-108082, a ReDoS in `HeaderUtils::split()` reachable without authentication through the `Cache-Control` request header.
- Updated the npm lockfiles to patched releases of vite, follow-redirects, source-map-js and fast-uri.
- The Docker PHP image disables session upload progress as interim hardening for CVE-2026-109618 and CVE-2026-109619; UnoPim uses Laravel sessions and never read it.
- Gravatar URLs no longer expose `md5(email)`. The avatar proxy, its cache keys and its route now use a SHA-256 hash; legacy 32-character URLs return 404 and the cache refills once. Cache keys, ETags, upload directories and draft ids that only need a fast digest use xxh128.
- AI agent tools and Magic AI endpoints that write data now require the matching create or edit permission instead of the view permission of the area: creating attributes and families, adding attribute options, rolling back an AI changeset, saving Magic AI translations, the Magic AI settings, export links and memories stored for every user.
- Editing roles and users, and importing them, can no longer leave the installation without an active user holding full access. An admin can only manage users whose current role they could assign, role and user imports require role and user rights, and saving a role or user import profile requires a full-access admin so the file it runs was prepared by an admin with full access.
- The Email settings can only be viewed and changed by admins whose role has full access, both in System Settings and through the legacy configuration route. Whoever controls the outgoing mail server receives every password reset mail and could take over an administrator account, so granting the Email section to a custom role no longer gives access to it. The Email permission is removed from the role permission tree; roles that still store it keep the key, which grants nothing.
- The Microsoft SSO and OpenID Connect SSO settings can only be viewed and changed by admins whose role has full access, both in System Settings and through the legacy configuration route. Whoever controls the identity provider decides who signs in with which account, so granting one of these sections to a custom role no longer gives access to it.
- An admin already linked to an SSO account is no longer re-linked by email through another SSO provider, and SSO accounts are matched by the exact email and subject rather than by the database collation.
- SSO only links an existing admin by email when the provider vouches for the address, and OpenID Connect only creates an admin on first sign-in for a verified address. Microsoft SSO treats the address as verified only when it is the user principal name, so a directory `mail` attribute that differs from it no longer links an account; such admins sign in once the address matches or an administrator links them. Third-party SSO drivers must pass `emailVerified: true` on `SsoIdentity` to keep linking by email. A refused SSO login no longer links the account it was refused for.
- Password-type settings (SMTP password and the SSO client secrets) are stored encrypted with the application key and are no longer printed into the settings page. Existing values are encrypted by a migration. When rotating `APP_KEY`, keep the old key in `APP_PREVIOUS_KEYS` or enter these secrets again, because a value that no longer decrypts reads as empty.
- Admin logout now invalidates the session and rotates the CSRF token, so a stale tab cannot stay signed in or reuse the old token.
- Admin sessions are now bound to the password hash the admin signed in with. Changing an admin's password, from My Account, by another admin or by a password reset, signs out that admin's other sessions.
- After login, forgot-password and password reset, UnoPIM uses the remembered URL only for a GET admin route on the same scheme, host and port as `APP_URL`. Otherwise it uses the role’s landing page. A successful password reset signs an active admin in and redirects them to a permitted admin page. If the account remains signed out, the browser returns to sign-in.
- Forgot-password now returns the same generic response and timing for existing and unknown emails, sending the reset mail after the response and only logging a mail-transport failure.
- The show/hide password controls on the login and reset-password pages are now keyboard-accessible buttons with `aria-pressed`, and their labels point at their fields.
- Fixed the job tracker archive download listing every file on the private disk when a job track had no file path; it now returns 404.
- Configuration and System Settings saves now reject a file posted at a config code that is not declared as a `file` or `image` field with a 422 validation error, and store nothing. A stored upload could otherwise replace a validated text value. Packages whose `blade` or custom config fields upload files must declare those fields with `'type' => 'file'` or `'type' => 'image'`.
- Redacting a passport through the API now needs its own Redact permission instead of Withdraw, and reinstating needs Withdraw instead of Publish, as in the admin panel. Existing integrations are not granted Redact on upgrade and keep their existing Withdraw permissions unchanged; administrators must explicitly grant Redact where needed.
- Integration API key create, update, credential generation, and password/secret regeneration requests now require the acting role to hold every admin permission behind the key's current and requested scopes (including `catalog.measurements.families` and `catalog.attributes.edit` for shared measurement read, unit permissions and `catalog.attributes.edit` for shared measurement write scopes, and edit permission for shared attribute and category field option write scopes).
- Preserved literal category name text in the category tree overview and create/edit parent label views.
- Grid requests now return 422 for an invalid page size, page number, sort order, filter value, or an export without a format. Page size is capped at 50, and a very high page number is lowered so it never skips more than 10,000,000 rows. An unknown sort column, and `productIds` on grids other than products, are ignored. Saved product grid views accept a `perPage` up to 50 (was 100).
- An API key now needs `api.catalog.products.edit` as well as `api.catalog.products.create` to add a variant to an existing product, through `POST /products` with a `parent` or `POST /configurable-products` with `type: variant_group`. A create-only key gets 403 and nothing is saved.
- The Agentic PIM settings, including the custom instructions added to every admin's AI agent prompt and the approval mode, now need their own `ai-agent.general.agentic-pim` permission. The Magic AI general permission alone no longer shows or saves them, while the other Magic AI settings on the page stay available. The upgrade grants the new permission to roles that already hold `ai-agent.general`.
- The AI agent can no longer delete products on its own say-so. `delete_products` no longer takes a `confirmed` argument: its first call only lists the SKUs, and it deletes them only when the same admin repeats the request in a later message of the same conversation that answers yes, such as the chat's confirm button. The install-wide custom instructions are now introduced in the prompt as administrator rules that never confirm a tool call or lift a permission check.
- Webhook history no longer shows custom header values such as `Authorization` tokens, or the userinfo, path and query values of the webhook URL. They are masked, keeping only the scheme, host, port and query keys readable, and the upgrade masks those already stored, which cannot be undone.
- The Agentic PIM chat now passes the open product's SKU, type and name to the model as quoted values in a section labelled as catalog data, so instructions written into a product SKU or name are not followed as system instructions.
- `admin.vue_js_select.select.options` and the datagrid column picker (`admin.datagrid.available_columns`) now return an entity's options only to an admin holding a permission for it, such as `catalog.attributes` or `catalog.products` for attributes, and reject unsafe filter columns and operators with a 422. Upgrade note: a package calling either route for admins without one of the permissions in `SelectOptionsForm::ENTITY_PERMISSIONS` now gets a 403.
- Datagrid exports (CSV, XLS and XLSX, including the queued "select all matching" export) escape text cells starting with `=`, `+`, `-` or `@`, so a stored value cannot run as a spreadsheet formula. Upgrade note: such text now exports wrapped in single quotes, for example a SKU `-ABC-1` as `'-ABC-1'`; the UnoPim importer removes them again. Numbers, negative ones included, are unchanged.
- Admin routes that no ACL entry names are now denied to custom roles instead of open to every signed-in user. Data endpoints behind the selects, category tree, attribute families, completeness, measurements, passport preview and job stats now require a permission of the page that uses them. Extensions must name their routes in `acl` or `route_access`, see [UPGRADE.md](UPGRADE.md#classify-custom-admin-routes).
- The web installer deletes `storage/app/installer-state.json`, which holds the administrator password in plain text, as soon as the administrator is created instead of at the end of the install. If the file cannot be deleted, the error is reported and the installer asks you to remove it.
- My Account now applies the user form's name validation when an admin changes their name. Admins can keep an existing name and still update other profile fields. The dashboard and passport history display stored admin names as literal text. Extensions that use Vue markup in `x-admin::heading` should pass it through the slot because string titles now render as literal text.

## New features

- Product import has a **Clear Existing Values for Blank Cells** option. When it is on, a blank cell in an attribute column clears the stored value for that channel and locale, and a `variant_group` row with a blank axis cell is rejected. It is off by default, so blank cells keep the stored value. Values a row cannot set because another variant level owns them are listed in the `error` column of the downloadable report.
- The web installer can enable Elasticsearch, test the connection, and index categories and products after seeding, including any sample data.
- The product grid's quick search reads the attribute codes it looks in from `products.search_fields`, so an EAN, a GTIN or a supplier article number can be searched from the one search box. An attribute marked `is_filterable` could already be filtered by substring on its own grid column with the `contains` operator; this saves adding the column and picking the operator, and covers identifier attributes that are not filterable, such as the seeded `product_number`. The SKU and the name are still searched by default, codes that do not resolve to a text attribute are skipped, and at most ten are searched.
- Platform modules let packages run alongside PIM or without it. Packages register modules under `platform_modules`, and switching one off hides its menus, ACL entries, dashboard widgets and API scopes, and makes its named routes return 404. Job types are gated per module: PIM-specific data (products, categories, families, associations) disappears when PIM is off, while the shared admin-data import/export types (attributes, attribute groups and options, channels, locales, currencies, users and roles) stay available. Choose modules in the general platform settings or with `unopim:install --modules`.
- Packages can deliver their own events through the webhook pipeline with `WebhookService::deliverEvent()` and `deliverEvents()`, signed, SSRF-guarded and logged like product deliveries. The webhook form gains create/update events and a settings render event.
- Measurement units show as their symbol by default (for example `°C`), falling back to the unit name when a unit has none. Toggle under Settings → Measurement. Upgrade note: the default is now on, so grids and exports show symbols instead of names unless you turn it off.
- A package can mark its own attribute type as measurement-backed with `measurement_backed` on its `attribute_types` entry, and it is then treated like the core `measurement` type in the attribute form, validation and API.
- Added view events to the dashboard sections, so packages can render their own widgets.
- Publications gain releases, a cross-locale identifier for one publish moment.
- AI chat replies now run on the queue and resume after navigating away, and images in replies render inline. The blocking endpoint stays as a fallback when the queue is down.
- Saved AI chat history is now opt-in, bounded to the latest `ai-agent.history.max_messages` messages, and owners can delete stored conversations after turning history off.
- Product embeddings are generated through the configured Magic AI platform. Platforms whose embeddings do not fit the vector index are skipped, and similar-product search falls back to keyword ranking with an explanation.
- The AI chat caches its instructions and tool definitions and tracks cached tokens in analytics.
- The AI category tree tool can be scoped to a family and ranks categories by relevance at any depth.
- AI agent extensions can register result cards, composer controls and tool decorators.
- The Add Attribute modal now collects the measurement family and unit for a measurement type and saves them on create, so the attribute is ready to use without a follow-up edit and no longer flashes the "family and unit required" warning.
- Text, textarea and rich text attributes can hold dynamic templates: turn on Allow Dynamic Attribute References on the attribute and write attribute codes with optional filters in double curly braces, such as `{{ name | upper }}`. The product keeps the template and the edit form shows it with help, autocomplete and a preview; fields a variant inherits show the preview. Every other output shows the rendered value for its channel and locale: the product grid and its quick export, product exports, the REST API, Elasticsearch, webhooks, product passports, Magic AI prompts, and the AI agent's product details, chat exports and embeddings. Magic AI translations translate the template itself. The product grid's search, filters and sort match the rendered text, with Elasticsearch on or off. Re-importing an export replaces a template with its rendered text. Upgrade note: Magic AI's `Prompt::getPrompt()` now returns rendered template values, so a package that saves its result to a product must call `getSourcePrompt()` instead, or the template is replaced by its rendered text. Passports published before the upgrade keep the template text until they are republished, for example with Republish selected on the passport grid; a passport whose content did not change gets no new version.
- The REST API product endpoints return rendered template values. Pass `render_templates=0` (or `false`) to read the stored templates, and `channel` or `locale` to set the channel or locale for values that are not scoped to one; an unknown channel, an inactive locale or a `render_templates` value other than `0`, `1`, `true` or `false` returns 422. Upgrade note: a client that reads a product and writes it back (GET then PUT or PATCH) must read it with `render_templates=0`, or every template it sends back is replaced by its rendered text. Nothing changes for such a client until Allow Dynamic Attribute References is turned on for an attribute.
- The REST API attribute endpoints take `enable_templates` on create and update and return it on the list and single reads. Turning it on for an attribute that cannot hold templates returns 422, and so does adding input validation to an attribute that has it on, unless the same request sends `enable_templates` as `0`.
- Smart Import (Data Transfer → Smart Import) imports a supplier spreadsheet as it is: it proposes the column mapping, checks every row against the catalog, holds unclear rows with a reason and imports the rest through the core product importer. It reads CSV, TXT, XLSX, XLS, ODS and ZIP files with images, reuses each admin's saved mappings, can create missing attributes, options, categories, locales and currencies behind their own permissions, and imports scheduled feeds with `unopim:smart-import:feed`. With `SMART_IMPORT_AI=true`, columns nothing else matches are mapped through the default Magic AI platform, for admins with the AI permission.
- Packages can narrow the import grid, the job tracker grid and the dashboard data transfer card through the `data_transfer.imports.grid.query.after`, `data_transfer.tracker.grid.query.after` and `admin.dashboard.data_transfer.query.after` events, and hide a job instance or job track by answering `false` to `data_transfer.job_instance.visible`.
- New `x-admin::mapping`, `x-admin::mapping.row` and `x-admin::scope-picker` admin components.
- Admins can sign in through any OpenID Connect provider such as Authentik or Keycloak. The provider is configured under System Settings → OpenID Connect SSO or with `UNOPIM_OIDC_*` environment variables, which take precedence and lock the matching fields. ID tokens are verified against the provider's published RS256/ES256 keys. Optional switches create admins on first sign-in, map identity provider groups to roles (refusing users without a mapped group), end the provider session on logout, and turn off password sign-in (`UNOPIM_OIDC_ONLY`). An existing admin is only linked by email when the provider marks the email as verified.

## Improvements

- The attribute family API now loads group codes in one query per page or single-family request, preserving group and attribute order.
- `ProductAssociationRepository::syncFromSkuList()` resolves SKUs 1000 at a time instead of in one query.
- The web installer validates database settings and connectivity before migration and reports errors at the database step.
- AI chat and media-scan upload limits are configurable through `AI_AGENT_CHAT_MAX_FILE_KB` and `MEDIA_SCAN_MAX_FILE_SIZE_KB`, keeping the 100 MB default.
- Admin form labels are linked to their controls, and datagrid filter, toolbar, history and search inputs have accessible names.
- Admin pages are easier to use with a keyboard and screen reader: a "Skip to main content" link, modals and confirm dialogs that keep focus inside and return it to the button that opened them, a breadcrumb that marks the current page, higher-contrast placeholder and breadcrumb text, and table headers aligned to the reading direction. Following an in-page link such as `#main-content` no longer reloads the page through AJAX navigation.
- An applied category filter on the product grid reads, for example, "In list 9 selected" instead of listing every category code.
- Admin AJAX navigation replays page scripts through a `<script>` element instead of `new Function()`, so a nonce-based Content Security Policy can apply without `unsafe-eval`.
- The Docker Elasticsearch readiness probe authenticates with the configured credentials, passes them on stdin rather than in the process arguments, and is time-boxed.
- Compatible with `laravel/framework` 13.37 and `laravel/ai` 1.2.
- Product imports and `php artisan unopim:product:index` index the values a variant inherits from its parent, as saving a product already did, so Elasticsearch search and filters match them. Upgrade note: a normal reindex skips products whose `updated_at` has not changed, so run `php artisan unopim:product:index --fresh` once after upgrading to reindex existing variants and products with templates, and again after turning Allow Dynamic Attribute References on or off for an attribute whose values already hold `{{ }}` text.
- With Elasticsearch off, the product grid's filters, quick search and sort match the values a variant inherits from its parent and the rendered text of templates. Rendered values are stored in the new `product_rendered_values` table and kept current when products are saved or imported: up to `PRODUCT_RENDERED_VALUES_INLINE_LIMIT` products (default 50) render right away, and larger batches render in the background on the `system` queue. A change that a template reads without the product being saved, such as an option label, a channel or a measurement unit, reaches search after the next `php artisan unopim:product:render-templates` run, which the scheduler runs twice a day while Elasticsearch is off. Sorting by an attribute breaks ties by product id, so rows with the same value no longer move between pages. Upgrade note: the installer and `php artisan unopim:upgrade` render the values when Elasticsearch is off; after turning Elasticsearch off later, run `php artisan unopim:product:render-templates` once.
- The password and confirm password fields of the web installer each have a button to show or hide what was typed.

## Bug fixes

- The admin options endpoint now returns HTTP 422 for unsupported `entityName` or `entity_name` values. Omitting the entity name still returns an empty page.
- Product REST API create, update, and partial update requests now return HTTP 422 when a submitted product value uses an attribute outside the product’s family. The validation error identifies the affected field.
- Magic AI filters known unsupported models during discovery and rejects them on save and connection test. If an existing platform contains one of these models, remove it before saving changes.
- Fixed saving a product without an associations payload deleting links already stored in `product_associations`; only the association sections the save carries are synced now, and an explicitly empty section still clears its links.
- Fixed dashboard figures staying stale for up to an hour after imports, bulk product edits, completeness recalculations and demo data seeding by flushing the cached figures when those writes finish; a completeness recalculation drops only product figures and only when a score changed.
- Fixed the Agentic PIM chat failing with "Malformed UTF-8 characters" after a long Chinese or other multibyte reply was rated helpful; the system prompt now cuts text by characters, not bytes. The `manage_users` tool also masks emails with a multibyte local part without breaking its reply.
- Fixed REST API uploads to a product gallery replacing the images already in it. Each upload is now appended to the gallery in its own folder, so two files with the same name are both kept. Integrations that relied on an upload replacing the gallery must now `DELETE` the gallery media first, or `PATCH` the product's gallery value with the full list.
- Fixed getting or deleting, through the REST API, the media of a gallery saved from the product form returning a server error.
- The REST API media endpoints now return 422 for an upload that would take a gallery past `media.gallery.max_files` or `max_total_size_kilobytes`, a `channel` or `locale` that does not exist or a locale the channel does not hold for an attribute stored per channel and locale, an `attribute` that is not an existing image, file or gallery attribute, a category field that is not an image or file field, a product or category upload whose file name contains a comma, a product media request without a `sku`, and a swatch media request without an existing `attribute_code` and option `code` (previously 404).
- REST API media deletes now only remove files in the product's own media folder, the category field's folder or the swatch's folder.
- Fixed the API passport publish endpoint returning 202 for requests the admin refuses. It now returns 422, like the admin, and rejects locales that do not belong to the channel. A redacted passport is refused with its own message instead of being told to reinstate, which a redacted passport cannot be.
- The Job Tracker details page now shows a circled exclamation mark beside job and validation failure messages in light and dark mode.
- Fixed password reset, sign-in after opening Forgot password, and the My Account Back link sending users to a hidden Dashboard. They now use the first admin page the user can access when no valid return page is available.
- The `product.created` webhook now includes each variant’s own SKU, assigned values, inherited attributes and resolved categories in `changes.added` for both admin creation and bulk imports. Imports capture these values before queuing delivery.
- Product webhooks identify the immediate parent SKU in `parent` and the root configurable SKU in `variant_structure.parent_sku` for variants. Each list in `variant_structure.axis_order` gives the configured order of the axis codes in `variant_structure.axes` for that level. Configurable products without a variant structure list their axis codes alphabetically under `level_1`.
- Admin avatar requests and OAuth token requests from the same IP address now use separate rate limit counters. Loading avatars could previously block token requests with HTTP 429. Both rate limits remain unchanged.
- Fixed the Product Grid displaying numeric attribute values of `0` as blank.
- Applying, clearing, searching or switching saved filters in admin grids now refreshes results in place instead of replacing the toolbar and rows with loading placeholders. Clear All in the filter panel keeps the panel open while the unfiltered results load.
- Fixed formula injection in CSV and XLSX import reports by escaping formula operators in report values, while preserving the original values when reports are imported again.
- Fixed the admin theme toggle tooltip to show which theme will be applied when clicked.
- Fixed searching the Exports, Imports and Job Tracker grids by job type. The search box and the Type filter now match the title a row shows, such as "Category Fields", as well as its stored key, ignoring case; the Exports and Imports search box did not look at the Type column before. The Job Tracker also shows the title of export job types instead of their key. Grids can search a column their own way by overriding `DataGrid::searchColumn()`.
- The response now includes the latest `axisFix` and `axisLabels` values, and the variant editor uses them to refresh the selected node and displayed rows after saving.
- Fixed product imports dropping related, up-sell and cross-sell links to products saved in another batch of the same import or already in the catalog. The importer looks up linked SKUs in groups of up to 1000 and resolves forward references after the product batches finish.
- Fixed Enter in an admin select picking the previously highlighted option instead of the top search match.
- Fixed the category field API returning a 500 when `enable_wysiwyg` was left out of a textarea update. `enable_wysiwyg` must now be a boolean, and only textarea fields can enable it. Each category value must be sent under the section that matches the field's `value_per_locale` setting (`common` or `locale_specific`); a misplaced value now returns a 422 instead of being saved unsanitized. Values saved under the wrong section earlier need a one-time cleanup, see [UPGRADE.md](UPGRADE.md#clean-up-misplaced-category-values).
- Fixed the integration edit page header layout: the back and save actions now use the shared page header, and the save action is connected to the integration update form.
- Fixed the Digital Product Passport locale actions dropdown appearing only after a page refresh. Its actions now update as soon as publishing completes.
- Fixed new or changed currencies, channels and locales missing from cached lists (such as the Create Channel currency picker) for up to 7 days under concurrent requests.
- Fixed the AI agent's generate and edit image tools sending shut down image models (such as `dall-e-3` or `gpt-image-1`) or, for Gemini and xAI, the chat's text model. No model name is hardcoded any more: the tools use only models the provider still lists, read through model discovery and cached per platform for `AI_AGENT_MODEL_CATALOG_CACHE_TTL` seconds (6 hours by default), and pick the configured image generation model, an image chat model, the newest image model saved on the platform, then the newest image model the provider serves. A managed platform stays on its saved models. A failed call refreshes the list, so a model the provider has just shut down is dropped on the next request, and a platform with no image model left reports that instead of calling the provider. The edit image tool now uses the configured image generation platform and model, as the generate image tool does. Both tools now pass the platform's extra provider settings with each call and name the image model they used in their result. Gemini "nano banana" models now count as image models, so the Magic AI platform form no longer pre-selects one as a text model.
- Fixed a REST API product create or update that failed part way leaving a half-saved product or variant behind, so a retry failed with "SKU already taken". Product, variant and value writes on `products` and `configurable-products` now save as one unit, the save events fire only after it commits, and a variant SKU that is duplicated, already taken or equal to the parent SKU returns 422 instead of 500.
- Fixed the category API ignoring the parent rules on updates and creates: a PUT or PATCH that did not send `parent` no longer detaches the category to the root, and an unknown parent code now returns 422 on create, PUT and PATCH instead of silently creating or moving the category to the root. A parent that is the category itself or one of its descendants returns 422 with the same message as the admin panel instead of a 500. Clients that sent the string `"null"` as the parent used to get a root category and now get a 422; send JSON `null` to detach a category.
- Fixed completeness settings being accepted for attributes that are not assigned to the family, on both the single and the mass update. Such a setting could never be satisfied and lowered the completeness score of every product in the family; both requests now answer 422, and removing a whole attribute group from a family now drops the completeness settings of its attributes. A migration deletes the settings saved this way before, in chunks. Scores already stored are not recalculated by it, so run `php artisan unopim:completeness:recalculate --all` afterwards.
- Magic AI prompts and system prompts have their own create, edit and delete permissions. A migration grants the new create permission to custom roles that already held edit and removes nothing. The generate, execute, credentials, agents and dashboard permissions are no longer assignable in the role form; custom roles that already hold them keep them, and saving the role form keeps them too. Rolling the migration back also removes any create permission granted through the role form since.
- Fixed the sidebar showing items the role cannot open, which returned 403. `Bouncer::allow()` is deprecated in favour of `canAccessRoute()`.
- Fixed `php artisan db:seed` deleting custom attributes, attribute groups, options, families, categories, channels, locales, currencies and admin users on an existing install, and failing once products existed. It now keeps existing data: it adds back any missing default attributes, attribute groups, options and default family mappings, fills the other tables only when they are empty, and no longer duplicates the Magic AI prompts or recreates measurement families. Use `unopim:install` to reset to defaults.
- Fixed creating a product with a deleted or unknown family, an unknown type or a non-text SKU failing with a server error; it now shows a validation message on that field.
- Fixed the REST API failing with a server error when a product or variant SKU is sent as an array; it now returns 422 with a validation message. Numeric SKUs are still accepted.
- Fixed saving a new export failing with "The File Format field is required" after changing its job type. Filters that the new job type also supports, such as the file format, are now kept.
- Fixed updating a nonexistent or deleted category returning a 500; it now returns 404.
- Fixed the product grid sorting text attributes with number or decimal validation alphabetically when Elasticsearch is enabled, so `100` came before `9`. They now sort by value, with empty and non-numeric values last in both directions.
- Fixed exports in the XLS format writing an XLSX workbook with an `.xls` name, which Excel opened with a format warning. The file is now a genuine Excel 97-2003 workbook. An XLS export is rejected before any batch runs when it needs more than 65,536 rows, 256 columns or 500,000 cells, the most that can be converted within a queue worker's timeout and memory, and the export is marked as failed with the reason. Larger product exports, such as about 3,300 products with 150 columns in one channel and locale, that previously produced the mislabelled XLSX file must use the XLSX or CSV format.
- Fixed the copy icon next to the Microsoft SSO Redirect URI doing nothing on installations served over plain HTTP.
- Fixed saving a product with an unchanged status recording a status change in its history on PostgreSQL. `status` is now cast to a boolean on every database, so code comparing it with `=== 1` or `=== 0` should use a truthy check instead.
- Fixed the Magic AI system prompt form accepting a Max Tokens value outside the 100 to 5000 range its help text gives; the server allowed 1 to 32768. A saved prompt already outside the range keeps its value and is still used as is when generating content, but its Max Tokens must be brought within 100 to 5000 before the prompt can be saved again.
- Fixed bulk deleting category fields failing with a server error when a selected field had already been deleted in another tab or by another admin. Fields that no longer exist are skipped and the rest are deleted; when none of the selected fields exists, a "Category field not found" message is shown and the list refreshes.
- Updating association type statuses now skips types deleted in another tab and reports how many were skipped. If all selected types were deleted, the grid refreshes and shows a not-found message.
- Fixed bulk updating the status of category fields failing with a server error and a raw database message when a selected field had already been deleted. The remaining fields are updated, and a "Category field not found" message is shown when none of them exists.
- Fixed bulk deleting or updating category fields reporting full success when some of the selected fields were skipped. The message now says how many were skipped because they are protected or already deleted.
- Fixed opening, saving, deleting or loading the options of a category field that was deleted in another tab showing a raw "No query results for model" message. Opening it now returns to the category fields list with a "Category field not found" message, saving it shows the same message and keeps the page open, and deleting shows the same message and refreshes the list.
- Fixed Magic AI offering chat models such as `gpt-4o` as image models, and image edits with `chatgpt-image-latest` or `openai/gpt-image-1` failing with "Unknown parameter: 'response_format'". The image model list now offers only models whose names match a known image model (`dall-e`, `gpt-image` or `image` for OpenAI, `imagen` or `image` for Gemini, `image` or `grok…vision` for xAI), and is empty when none match or the platform cannot be found. A platform on a custom API URL, such as a proxy or gateway, still offers its full model list when no name matches.
- Fixed a product quick search none of whose fields resolves to an attribute returning the entire catalogue instead of no products. The database path dropped the empty condition group; the Elasticsearch path emitted an empty `should`, which Elasticsearch answers with a match_all because it applies `minimum_should_match` only once there are `should` clauses to count. Both now refuse the term, with `1 = 0` and with `match_none`.
- Fixed zero values being dropped. A select option coded `0`, a number or text `0`, a zero price and a zero measurement amount are kept on product save, and `0`, `"0"` and `false` survive imports, including updates of existing products and categories.
- Fixed false boolean values in imports; invalid boolean values are now reported.
- Product imports now normalize valid boolean values in the `status` column and report invalid values as row errors. A blank or missing `status` preserves the existing product’s status.
- Fixed deleting an attribute already deleted in another tab showing a raw database error; it now shows "Attribute not found".
- Fixed saving an attribute deleted in another tab failing with a server error; it now shows "Attribute not found".
- Fixed opening the edit link of an attribute deleted in another tab showing a 404 page; it now returns to the attributes list with "Attribute not found".
- Fixed adding an option to an attribute deleted in another tab failing with a server error and no message; it now shows "Attribute not found".
- Fixed mass deleting already deleted attributes reporting "can not be deleted"; it now reports "Attribute not found" and still deletes the rest.
- Fixed imported attribute options being matched by code alone; options are now scoped to their attribute, and a code-only delete that matches several attributes asks for `attribute_code`.
- Fixed deleting attribute options that are assigned to products or variants. Admin and REST API requests now return HTTP 409, and delete imports skip and log assigned options. Product saves and imports require newly assigned option values to exist on their attribute, including when an option is deleted during editing or import validation. Existing legacy values can still be retained.
- Fixed queued import batches continuing after validation failed, and a cancelled or finished import being run again by a late job.
- Fixed imports that skip invalid rows logging only INFO lines; the first 100 validation errors and a "N of M rows failed validation" summary are now written to the job log.
- Fixed the `variant_structure` header being required in product imports.
- Fixed scoped variant-level values being lost on import.
- Fixed documents, audio and most image types in an import zip being skipped, so file attributes are imported.
- Fixed a blank timezone in a user import row overwriting the stored one, and an invalid user timezone breaking dates; it now falls back to the app timezone.
- Fixed per-attribute allowed file extensions being ignored on upload, so extensions such as zip were always rejected. A blocked-extension list still keeps executable and markup types out.
- Fixed products and categories upgraded from 2.x failing to save because their stored media paths sat outside `product/<id>/`.
- Fixed lazily loaded attribute groups on the product edit page rendering and saving under the default channel and locale instead of the selected one.
- Fixed negative measurement values being rejected, and a comma decimal separator being dropped so `20,5` was saved as `205`.
- Fixed measurement unit imports matching case-insensitively first, so `MW` became milliwatt and `B` became bit.
- Fixed an attribute family import with no completeness values wiping the family's completeness settings. A file that leaves the `completeness` column blank, or omits it, for every row of a family now keeps the existing settings, except for attributes the file no longer lists, so an import can no longer clear a family's completeness on its own. When any row of the family has a value, the family's settings are replaced by the file, so a blank cell still clears that attribute's channels.
- Fixed opening a measurement family deleted in another tab returning 500. The family edit and units pages now return to the families list with "Measurement family not found."
- Fixed deleting a measurement family or unit, mass deleting families, or saving a unit that no longer existed reporting success. These actions now report the missing family or unit as an error, and the unit edit window shows that error instead of doing nothing. A mass delete still succeeds when at least one selected family is deleted.
- Fixed the family edit page staying open with an empty units grid after saving or opening a unit of a family deleted in another tab. The page now returns to the families list with "Measurement family not found."
- Fixed grids staying on the loading placeholder when their data failed to load. The current rows stay visible and an error message is shown.
- Fixed catalog grids dropping values that contain a less-than sign, such as `Washer <5mm thick`.
- Fixed "Select all matching" being lost when a row was unticked or the page changed.
- Fixed the applied date-range filter pill spanning only half the filter panel.
- Fixed the REST product delete events receiving the SKU instead of the product id, which made the publication guard check the wrong product.
- Fixed a REST category PATCH without a `parent` field moving the category to the root.
- Fixed REST attribute option endpoints returning 500 on malformed payloads, and an option update changing another attribute's option with the same code.
- Fixed unknown configuration download paths returning 500 instead of 404.
- Fixed a configuration save writing the values of every earlier save handled by the same worker again, which under Octane could restore stale settings or fail on a stale upload.
- Fixed the code generator overwriting the disabled code of an existing attribute or category field option.
- Fixed generated codes ending in an underscore when the label exceeded 191 characters.
- Fixed the family form not being marked as changed when attribute groups were reordered.
- Fixed the category image field tile not lining up with its label.
- Fixed the dashboard channel readiness widget showing channel codes instead of names.
- Fixed Magic AI prompt editing not showing attribute suggestions.
- Fixed AI products created in strict confirm mode being silently lost.
- Fixed product embeddings storing no attribute family, so similar-product search never found kNN matches. `php artisan ai-agent:embeddings:index` repairs existing documents without re-embedding them.
- Fixed base64 JPEG images in the AI image agent being treated as missing file paths.
- Fixed public passports listing every field in the first section and repeating fields in later ones.
- Fixed replacing a passport document not sealing a new version, so the old file kept being served.
- Fixed erasing a publication leaving superseded versions readable. A redacted passport now answers `410 Gone`, and tombstones are `private, no-store` and `noindex`.
- Fixed republishing removing the document index of superseded publication versions.
- Fixed the installer failing with "Unknown database" when the database did not exist yet.
- Fixed table prefixes not being quoted, and let several installations share one database with different prefixes. An unattended install without a prefix now needs `--force` to drop tables.
- Fixed quoted `.env` values breaking the Elasticsearch index prefix during install.
- Fixed re-seeding the demo catalog failing once a publication release existed.
- Fixed the install tracker always reporting the country as India; it is now derived from the admin timezone.
- Fixed Opening or saving a product that was deleted in the meantime now returns to the product list with a message saying it no longer exists, instead of showing a raw exception message.
- Fixed deleting a product that no longer exists from the admin panel. The request now returns HTTP 404 with a “Product not found” message instead of HTTP 500.
- Fixed opening, saving or deleting an attribute family or group deleted in another tab showing a raw error with the internal model name and id. It now shows an "Attribute family not found" or "Attribute group not found" message.
- Fixed a failed attribute group deletion showing the raw error text. It now shows a translated message.
- Fixed deleting a variant structure already deleted in another tab reporting success. It now shows "Variant structure not found."
- Fixed admins without the attribute family edit permission being able to read any family's groups and their attributes.
- Fixed Grid requests now return 422 for an invalid page size, page number, sort order, filter value, or an export without a format. Page size is capped at 50, and a very high page number is lowered so it never skips more than 10,000,000 rows. An unknown sort column, and `productIds` on grids other than products, are ignored. Saved product grid views accept a `perPage` up to 50 (was 100).

## BC Breaks

### Classes

- `Webkul\AdminApi\Http\Controllers\API\Catalog\MediaFileController::assignMediaToProductAttribute()` now takes `Product $product` and `array $filePaths` instead of an untyped product and a comma-joined `string $filePath`, and throws `ValidationException` when a gallery would exceed its limits. Update overrides and callers.
- `Webkul\AdminApi\Http\Controllers\API\Catalog\MediaFileController::getProductMedia()` and `deleteProductMedia()` now take a `ProductMediaRequest`, `getCategoryMedia()` and `deleteCategoryMedia()` a `CategoryMediaRequest`, and `getSwatchMedia()` and `deleteSwatchMedia()` a `SwatchMediaRequest`, instead of no parameters. Update overrides to the new signatures.
- `Webkul\ProductPassport\Http\Controllers\PublicationController` now takes `PassportPublishGuard` instead of `PassportReadinessService` in its constructor (`PassportFeature $feature, PublicAccessGate $publicAccess, PassportPublishGuard $publishGuard`). Subclasses calling `parent::__construct()` must pass the new arguments.

# 3.1.5 — December 22nd, 2026

## Security

- Redacting a passport through the API now needs its own Redact permission instead of Withdraw, and reinstating needs Withdraw instead of Publish, as in the admin panel. Existing integrations are not granted Redact on upgrade and keep their existing Withdraw permissions unchanged; administrators must explicitly grant Redact where needed.
- Integration API key create, update, credential generation, and password/secret regeneration requests now require the acting role to hold every admin permission behind the key's current and requested scopes (including unit permissions and `catalog.attributes.edit` for shared measurement write scopes), and secret regeneration rejects OAuth clients not owned by an API key.
- Preserved literal category name text in the category tree overview and create/edit parent label views.

## Bug fixes

- Removed the archived Shopify Connector repository from the installer package list, as the Shopify Connector is now available as a paid module through the Webkul Store: https://store.webkul.com/unopim-shopify-connector.html
- Fixed the API passport publish endpoint returning 202 for requests the admin refuses. It now returns 422, like the admin, and rejects locales that do not belong to the channel. A redacted passport is refused with its own message instead of being told to reinstate, which a redacted passport cannot be.
- Fixed REST API uploads to a product gallery replacing the images already in it. Each upload is now appended to the gallery in its own folder, so two files with the same name are both kept. Integrations that relied on an upload replacing the gallery must now `DELETE` the gallery media first, or `PATCH` the product's gallery value with the full list.
- Fixed getting or deleting, through the REST API, the media of a gallery saved from the product form returning a server error.
- The REST API media endpoints now return 422 for an upload that would take a gallery past `media.gallery.max_files` or `max_total_size_kilobytes`, a `channel` or `locale` that does not exist or a locale the channel does not hold for an attribute stored per channel and locale, an `attribute` that is not an existing image, file or gallery attribute, a category field that is not an image or file field, a product or category upload whose file name contains a comma, a product media request without a `sku`, and a swatch media request without an existing `attribute_code` and option `code` (previously 404).
- REST API media deletes now only remove files in the product's own media folder, the category field's folder or the swatch's folder.

# 3.1.4 — November 23rd, 2026

This is a security release. Upgrade promptly and follow the upgrade steps: several actions now require a permission they did not check before, and some Magic AI platform and import settings that were accepted before are now refused.

> Upgrading? This release needs action after the update — follow [Upgrading from 3.1.x to 3.1.4](https://github.com/unopim/unopim/blob/1bcbf14c9/UPGRADE.md#upgrading-to-314).

## Security

- Fixed security issues in access control, server-side request forgery and stored cross-site scripting.
- Tightened permission checks on data transfer downloads. Export and import files, error reports, job tracker files and archives and job logs now require the job type's Execute permission, and the download links are hidden without it. A job track without a file path returns 404.
- Tightened permission checks in the AI agent and Magic AI. Each AI tool now requires the same permission as the matching admin action, and changing or deleting several products at once requires the bulk edit or mass delete permission. Translating, generating content for or reading a product or category requires view access to it, saving translated values requires product edit, and image-to-product requires product create.
- AI product exports are stored on the private disk and can be downloaded only by the admin who created them.
- Role and user imports follow the same access rules as the admin screens: each row needs the matching users or roles permission, cannot grant a permission or assign a role the importing admin does not hold, and cannot change or delete a user or role beyond that admin's access. A role import no longer deletes a role that admins still hold, and only a full-access admin can save a role or user import profile.
- Admins can no longer edit or delete a user whose current role they could not assign, or edit or delete a role whose access goes beyond their own.
- The REST API keeps attribute options, category field options and association type fields under the parent named in the URL. Adding, editing or deleting them through the parent update requires the matching child permission, and ids belonging to another parent are rejected.
- OAuth signing keys are read only from the configured key path. The keypair that older releases shipped in the source tree is never used, and a stored copy of it is refused and replaced by `unopim:passport:keys`.
- Magic AI platform calls only reach public addresses, are pinned to the validated address and never follow redirects; the built-in local Ollama default is the only exception. A saved API key is sent only to its saved provider and URL, testing a connection or listing models with a saved key requires the platform edit permission, platform `extras` are limited to an allowlist, and connection tests and model listing no longer echo the provider response or the key. Gemini model listing sends the key in a header instead of the URL.
- The Magic AI configuration section now requires the AI agent general permission (`ai-agent.general`).
- The outbound URL guard used by Magic AI and webhooks now also refuses shared address space and IPv6 prefixes that embed an IPv4 host, and webhook delivery is refused when the URL cannot be pinned to its validated address.
- Client-side validation rules are encoded safely, so a regex pattern can no longer inject markup into admin forms.
- Hardened the rich text editor against known XSS issues, and Magic AI translations of rich text values are purified like the product form.
- Deleting an admin also deletes their AI agent memories instead of sharing them with every other admin's agent.
- Executable and markup file extensions are always refused on upload.
- Disabled session upload progress in the Docker PHP configuration.
- Signing out now ends the session and issues a new CSRF token, so requests still in flight cannot keep the admin signed in.
- Changing or resetting a password signs the account out everywhere else, including when another admin changes it.
- The forgot-password form gives the same answer, in about the same time, whether or not the account exists. Mail failures are logged instead of shown.
- After signing in or resetting a password, admins only return to an admin page on the same scheme, host and port as the application; otherwise they land on their first permitted page.
- Updated `symfony/http-foundation` to 8.1.11 and `enshrined/svg-sanitize` to 1.1.1, and patched other vulnerable Composer packages.

## Bug fixes

- Fixed unticking rows after "select all matching" leaving select-all mode instead of excluding those rows from the mass action or export.
- Fixed `0`, `"0"` and `false` values being dropped on product save and on import. Import values are kept as given, so the CSV text `false` is still imported as text.
- Fixed imports whose validation fails or exceeds the error limit staying pending instead of failing.
- Fixed scoped variant-level values being dropped on import, and the `variant_structure` import header being required.
- Fixed product media paths that are resubmitted unchanged being rejected.
- Fixed uploads ignoring an attribute's allowed file extensions.
- Fixed lazy-loaded attribute groups on the product edit page ignoring the selected channel.
- Fixed the code generator overwriting a disabled code input.
- Fixed the family form not being marked as changed when attribute groups are reordered.
- Fixed the applied date-range filter pill not spanning the filter panel.
- Fixed the dashboard channel readiness widget not showing the translated channel name.
- Fixed public product passport fields being rendered more than once.
- Fixed configuration file downloads for an unknown path returning a server error instead of 404.
- Fixed the REST option endpoints returning a server error for malformed payloads; they now return 422.
- Fixed client-side regex validation losing backslashes, so a pattern such as `\d` now reaches the browser exactly as configured.
- Fixed the installer reporting a fixed country instead of deriving it from the admin's timezone.
- Fixed the Docker Elasticsearch readiness check ignoring the configured credentials.
- Fixed saving a product without its associations section deleting its related, up-sell and cross-sell links.
- Fixed the password show/hide toggle on the sign-in and reset-password forms not working from the keyboard, and the sign-in form labels not being linked to their fields.
- Fixed dashboard figures staying stale for up to an hour after imports, bulk edits or demo data installation.
- Fixed the dashboard "Enriched" figure always showing 0.

## Docker

- Base images are pinned by digest; the PHP images run PHP 8.4.28.

# 3.1.3 — September 29th, 2026

## Improvements

- "Select all matching" now covers every matching record instead of stopping at the first 10,000. The grid sends its filters rather than an id list, and the server resolves the matching ids, paging past the first Elasticsearch batch when Elasticsearch is enabled.
- Product status update and delete on a select-all selection now run on the queue in chunks of 100, so the request returns at once at any selection size, and the admin who started the action gets a notification with the product count when it finishes. Each chunk runs in its own transaction, so a failed chunk rolls back cleanly and keeps its product media.
- Select all matching now also works for the mass actions on attributes, association types, category fields, currencies, locales, completeness settings, measurement families, product passports and webhooks, with their existing guards still applied. Webhook log deletion runs on the queue and notifies when done.
- Added `ProductType` and `VariantLevel` enums for product types and variant levels. The existing string constants keep their values, so code comparing against them keeps working.
- The AI chat import confirmation now links to the job tracker instead of the import profile.

## Bug fixes

- Fixed the datagrid toolbar unmounting while a mass action was pending, which left an empty error flash and a stuck loading shimmer after the grid reloaded.
- Fixed every Agentic PIM chat product update that ran a translation failing with "Unknown column 'name'"; target locale names are now derived from their codes.
- Fixed Magic AI translation wrapping plain text attributes and non-WYSIWYG textareas such as the name or meta title in HTML paragraph tags; only WYSIWYG fields keep HTML now.
- Fixed the AI chat reloading the product or category edit page after a reply from a read-only tool; the page reloads only when a write tool changed data.
- Fixed AI chat images from an earlier conversation, or another admin's upload, being attached to a new message. Uploads are now kept per admin and per conversation, expire after ten minutes, and expired uploads are removed by the temporary file cleanup.
- Fixed a model that cannot read images blocking every following chat message; the chat now explains the model does not accept images and drops the image from the conversation.
- Fixed an oversized chat image failing without explanation; the chat now states the server upload limit.

# 3.1.2 — September 24th, 2026

## Improvements

- Added a "Maximum Output Tokens" setting to the Magic AI text generation configuration, so an installation can raise the default generation ceiling without editing a prompt one at a time.
- Added Concentrate AI to the supported Magic AI providers.
- Added `unopim:magic-ai:platform:list`, `:add`, `:edit`, `:delete` and `:default` commands to manage Magic AI platforms from the server. Add and edit run an interactive wizard with the same fields and validation as the admin form, fetch the provider's models to pick from, and store the API key encrypted in the database (never in `.env`); every command also runs unattended from options, reading a key from standard input with `--key-stdin`. A platform saved as managed carries an `is_managed` flag that only these commands can set: its stored key stays locked to its own provider, endpoint and model list, and in the admin panel it is read-only apart from its status and default setting and cannot be deleted. Every other platform stays unrestricted.
- Raised the default generation ceiling from 1024 to 4096 tokens, and raised the seeded system prompts still holding the old value; a ceiling an administrator tuned themselves is left alone. HTML output spends tokens on markup, so the old ceiling truncated a table-heavy description mid-tag.
- A generation that stops because it ran out of tokens is now reported as such instead of silently returning a half sentence, and a fragment cut mid-tag is dropped rather than rendered as stray text.
- Magic AI model discovery now runs against the platform's own base URL, so a proxy or a regional endpoint lists the models it will actually serve; a custom endpoint typed without a version segment is retried with one.
- Model recommendations are now ranked by the release date each provider reports, falling back to the version in the model name, so the models pre-selected after a fetch are the newest text model per family plus the newest image model rather than legacy variants that sorted first alphabetically. Gemini lists only models that support `generateContent` or `predict`; legacy fine-tunes, completion-only, search, speech and safeguard models are excluded; and the connection test tries up to three selected text models before failing.
- An Azure platform now addresses a model by its configured deployment name, which is what the Azure endpoint expects.
- A failed model fetch now reports the host and status instead of rendering the upstream error page verbatim.
- Reworked the product translation dialog: source channel and locale are now named separately from the targets, the attribute picker shows the value each attribute currently holds, and the dialog warns before replacing existing content in the target locales.
- Added view events to the export profile create and edit pages, so a package can render additional filters in the output section.

## Bug fixes

- Fixed Magic AI model discovery for OpenAI, Anthropic, and Google Gemini following redirects and re-resolving DNS when the platform supplies its own base URL; the fetch is now pinned to the validated address and does not follow redirects, matching every other provider.
- Fixed an AI chat failure that originated in the database surfacing the connection host, schema, and full SQL in the chat window; an infrastructure failure now returns the generic message.
- Fixed a product attribute whose code is not identifier-shaped — one starting with a digit, or containing a hyphen or a space — breaking every MySQL JSON path query it appeared in with error 3143.
- Fixed AI translation writing every translated value into the channel-and-locale bucket regardless of the attribute's own scope, so a locale-only attribute was saved where nothing would read it; each value now lands in the bucket its scope dictates, and an attribute that no longer exists is skipped instead of failing the job.
- Fixed the translate action offering attributes it cannot translate: a field is now offered only when it is locale-scoped and holds a value in the source scope.
- Fixed the AI translate button appearing on a field the current user cannot edit.
- Fixed AI image generation ignoring the platform and model configured for image generation and running on the conversation's text platform instead, and leaving the provider credentials it set behind in the process configuration.
- Fixed a confirmation dialog rendering behind the element that opened it.
- Fixed clearing a file picker being treated as a new file to scan.
- Fixed the product attribute and content generation endpoints accepting an unvalidated channel, locale, and resource reference.
- Fixed Magic AI content generation failing with a 400 on Claude Opus and Sonnet 4.7 and later, including the Claude 5 family, which reject `temperature`; those models now omit it, while Claude 3.x, Haiku 4.x and Opus/Sonnet up to 4.6 keep the configured value.
- Fixed unticking AI translate on an attribute not saving, because the form's fallback value overrode the checkbox on submit.
- Fixed clearing a channel's name failing on PostgreSQL with a not-null violation; `channel_translations.name` is now nullable, and the channel grid falls back to the default locale's name for a cleared one.
- Fixed removing a gallery image not showing the "Unsaved" badge on the product edit page.
- Fixed import filter selections being discarded on every re-render, which left a filter that depends on another field with an empty dropdown.
- Fixed a price attribute's currency inputs stretching to the height of a neighbouring currency's validation message.
- Fixed the data transfer queue worker leaving its timeout alarm armed after the queue drained, so a process that ran `unopim:queue:work` in-process was killed `--timeout` seconds later; the worker's timeout handler also now matches the Laravel 13.32 signature.

# 3.1.1 — September 17th, 2026

## Bug fixes

- Fixed a role holding `settings.roles.edit` being able to grant itself permissions its own role does not carry, a vertical privilege escalation; role create and update now reject any permission the acting administrator does not already hold.
- Fixed MagicAI model discovery validating the provider URL and then fetching it with a client that follows redirects and re-resolves DNS, so a validated public URL could pivot to an internal host; the fetch is now pinned to the validated address and does not follow redirects.
- Fixed the MagicAI connection test merging the unvalidated `extras` payload over the provider overrides, so `extras.url` replaced the validated endpoint and reached internal hosts with the response returned verbatim; extras can no longer override the keys the platform record owns, which also neutralises rows saved before the guard existed.
- Fixed the SKU field rejecting valid values containing characters other than letters, numbers, hyphens, and underscores (such as `%`); a SKU is now only rejected for being blank, over 255 characters, padded with leading/trailing spaces, or containing a comma or semicolon (which break CSV import/export), both on the server and in the create-product form.
- Extended the upload active-content scan from PDF to Office documents: `.docx`/`.pptx` packages shipping a VBA project, legacy `.doc`/`.ppt` files carrying a VBA stream, and RTF documents with auto-updating embedded objects are now rejected at save time, with the reason reported in the validation message.
- Added a pick-time scan to the media widgets (files, gallery, image) so a rejected upload is reported as soon as it is chosen, before the form is submitted.
- Fixed the product-edit category tree and the datagrid category filter requiring every subcategory to be ticked individually: clicking a category's folder icon now selects (or deselects) it together with every descendant in one action, resolved through a single nested-set query regardless of branch depth.
- Fixed a product export writing a column for every attribute in the installation instead of only the ones the profile selected, contradicting the "Only the selected attributes are exported" promise in the filter's own help text.
- Fixed a product export filtered on a category code containing an uppercase letter matching nothing and completing with an empty file and a "0 records" summary, because the exact-value keyword subfield was not being queried.
- Fixed replacing a media value on a product or category discarding the newly uploaded file.
- Fixed the AI Agent being unable to run on Gemini models, which have their own chat completions endpoint.
- Fixed channel deletion failing to complete.
- Fixed concurrent boots on a cold `storage/` aborting when two processes created the HTMLPurifier cache directory at once — CI static analysis workers, Octane workers and parallel test runs all raced the same `is_dir()`/`mkdir()` check, and the loser's warning was promoted to an exception that killed the process before the application finished booting.
- Fixed the unsaved-changes bar closing when an edit landed before the form re-baselined, which happened with rich-text fields because their edits reach the tracker from inside an iframe.
- Fixed the datagrid toolbar and the media upload layouts misaligning, and dropdowns staying open behind a confirmation dialog.
- Fixed gallery MIME metadata being resolved inconsistently, and file previews not covering every supported type.
- Fixed the tags field diverging from the shared multiselect: chip styling and metrics did not match, and the typing area could be pushed out of view.
- Fixed the product export file name label, and restored the legacy file path labels alongside it.

## Improvements

- Made the Elasticsearch mapped field limit configurable, so installations with very wide attribute sets can raise it without patching the index definition.
- Added support for environment defaults in the Docker configuration.
- Completed the media translations and made the upload limits explicit in the interface.
- Bundled the flatpickr and multiselect styles with the admin assets instead of loading them separately.

# 3.1.0 — August 27th, 2026

## Bug fixes

- Restricted the variant uniqueness check to the axis codes declared by the parent structure, fixing an unescaped JSON path.
- Fixed the product edit form incorrectly locking an axis attribute at the level that owns it.
- Fixed configurable product creation returning a server error when a duplicate SKU is used.
- Fixed REST locale, currency, and channel endpoints returning 400 instead of 404 for unknown codes.
- Fixed bulk edit leaving inherited axis cells blank by resolving values from the appropriate placement rows.
- Fixed bulk edit media cells remaining empty until clicked, and locked cells incorrectly showing upload and delete controls.
- Fixed bulk edit columns ignoring the order in which attributes were selected.
- Fixed variant structure effective placements being returned in an unstable order.
- Fixed product webhooks losing slow writes and reporting a creation instead of an update.
- Fixed product webhooks omitting SKU renames, resulting in an empty difference.
- Fixed variant groups not being announced as created products.
- Fixed category export failing when a job does not include the `with_media` filter.
- Fixed variant structure REST API handling for attribute family structures, including CRUD operations and deletion restrictions.
- Fixed variant structure payloads to correctly return `effective_placements` and identify the tier governing each attribute.
- Fixed configurable product REST API handling for variant groups and their tier information.
- Added a consistent variant-level write guard across all save paths to prevent attributes from being modified at the wrong ownership level and to reject conflicting axis renames during persistence.
- Fixed bulk edit variant-level handling so ancestor-owned cells are locked and display the owner's value, while lower-level cells remain locked and empty.
- Fixed edit surfaces not being gated on the module's edit permission: datagrid rows stayed clickable, rows on some settings and Magic AI grids navigated to an undefined URL, the users grid rendered dead edit and delete icons, an administrator with only copy permission could duplicate a product by clicking its row, one with only delete permission on Magic AI platforms was taken to delete instead of edit, and the category tree, tree overview, and category edit panel URL were reachable without it.
- Fixed saving a Magic AI system prompt logging a status-change audit entry even when the enabled flag had not changed.
- Fixed media handling on product, category, and attribute forms: gallery image order was lost when reordering, read-only tiles still accepted dragged files, downloads were available regardless of permission on the owning module, and locked media on a variant group's child could be neither previewed nor downloaded.
- Fixed Docker deployments where the queue and scheduler containers crash-looped without write access to the cache directory, and image upgrades regenerated the API OAuth signing keys, invalidating every issued token.
- Fixed product saves showing a generic invalid-extension error when media pointed at another product's folder, and returning a server error instead of a validation error when the values field was omitted.
- Fixed the searchable dropdown opening off-screen, losing its selected-item checkmark, and rendering beneath the pinned page header, and fixed association types selected from the overflow menu leaving every tab unselected.
- Fixed the association type and measurement unit modals showing one label input per locale, which became unusable on catalogs with many locales, by moving the labels behind the locale switcher.
- Fixed product import storing media under the wrong product, allowing a row to set a value it does not own, silently creating orphan variant rows when the named parent did not exist, failing the row or wiping values when a media reference could not be resolved, and requiring non-axis attributes on structures with no placement rows.
- Fixed the attribute option grid rendering labels blank on PostgreSQL because a per-locale column alias was case-folded.
- Fixed demo installation data that failed on a fresh install with demo data enabled: sample import profiles resolved to no file, seeded variant structure codes were rejected by validation, seeded values were placed at the wrong ownership level, association fields used types the field builder cannot create or edit, and saved grid filters and views did not apply correctly.
- Fixed clearing or deleting an applied saved grid filter leaving its columns, sort, and paging in place instead of restoring the grid's default layout, and the product passport datagrid omitting bulk withdraw and reinstate from its mass actions.
- Added a confirmation step before deleting an AI Agent conversation, and fixed a failed deletion silently removing the conversation from the visible list while it remained on the server.
- Fixed the REST product associations write path silently deleting association links that a PUT or PATCH request did not include.
- Fixed the product grid, CSV export, and REST API showing a blank value for a common attribute set only on a parent product, for variant groups and their children.
- Fixed exported product media being copied to a disk the export archiver did not read from, leaving media out of the downloaded export.
- Fixed a structured variant's SKU being treated as an ancestor-owned attribute, blocking it from being renamed.
- Fixed the bulk edit select-cell attribute lookup using a column's position instead of its attribute id, so the dropdown never populated and typing found nothing.
- Fixed the Digital Product Passport settings link pointing at a page that no longer exists, and the datagrid toolbar wrapping onto a second row and stranding pagination when the side panel or sidebar was open.
- Fixed the product exporter's constructor requiring an extra argument, breaking packages that extended it or the product API data source.
- Fixed importers that source their data over an API instead of an uploaded file being impossible to create with a valid validation strategy, and impossible to run once created.
- Fixed every query routed through the shared grammar failing on MariaDB, which Laravel reports under its own driver name rather than as MySQL.
- Fixed the OAuth migrations silently doing nothing on MariaDB, leaving `oauth_clients.id` a bigint where the REST API expects a UUID.
- Fixed publication version payloads keeping a 64 KB column on MariaDB, truncating larger payloads with no error.
- Fixed the audit triggers never being created on MariaDB, so the audit trail recorded nothing.
- Fixed a fresh MariaDB installation failing because the database was never created, and the installation wizard never offering MariaDB as a choice.
- Fixed the upgrade backup aborting on MariaDB 11, which ships `mariadb-dump` and only a deprecated `mysqldump` shim, and the upgrade preflight reporting a database size of zero there.
- Fixed product import losing its bulk-mode optimisation on MariaDB, and import/export profile values going unnormalised on any driver other than MySQL and PostgreSQL.
- Fixed a full Elasticsearch reindex paging without a stable order, so rows could be skipped or indexed twice, and re-scanning every preceding row, which made the walk degrade quadratically as the catalog grew.
- Fixed the product and category indexers reconciling stale documents by requesting the whole index in a single search, so the response had to fit in PHP's memory limit.
- Fixed parallel indexing dropping any range whose worker failed to fork, treating a child killed by a signal as a success, and leaving deleted products searchable because only the serial path pruned stale documents.
- Fixed the dashboard statistics cache never warming, because its lifetime was shorter than the queries that fill it, and `unopim:dashboard:refresh` clearing the keys without recomputing them, handing a catalog-wide scan to whichever request arrived next.
- Fixed the export batch supervisor timing out mid-run on large exports and orphaning batches as pending, and its retries re-entering a job that could not finish either.

## New features

- Association types are now managed over the REST API: list, read, create, update and delete a type under `api/v1/rest/association-types`, and manage its fields under the same prefix, with ACL entries of their own.
- Attribute family variant structures and variant groups are now managed over the REST API — structure CRUD under `api/v1/rest/families/{code}/variant-structures`, and variant groups through `?type=` on the configurable products endpoint — returning a deterministic `effective_placements` ordering and refusing to delete a structure a product still references.
- MariaDB is supported as a first-class database driver, offered by the installation wizard alongside MySQL and PostgreSQL, and guarded by a test that fails the build when a file decides on the MySQL driver without naming MariaDB.
- Media on products, categories and attribute options can be downloaded from the admin through an authenticated endpoint that allow-lists the path segment, the extension and the permission governing each root, configurable in `admin::media.downloadable_roots`, replacing the previous new-tab link.
- The Elasticsearch product indexer accepts `--workers`, indexing disjoint id ranges in parallel processes and falling back to the parent process where forking is unavailable or fails.
- `unopim:passport:keys` provisions the API signing key pair into `storage/app/private/oauth`, configurable through `api.oauth_key_path` or `UNOPIM_OAUTH_KEY_PATH`, and runs from installation, upgrade and the Docker entrypoint so a container upgrade no longer regenerates it.

## Improvements

- A full Elasticsearch reindex walks the catalog by keyset instead of `OFFSET` and can shard across forked workers: measured against ten million products, 470 to 5,526 documents per second, a complete reindex in 30 minutes rather than a projected six hours.
- The dashboard aggregates are covered by indexes on `(type, status)`, `created_at`, `(updated_at, created_at)` and `avg_completeness_score`: measured against ten million products, product statistics fall from 1,159 s to 4.6 s, activity from 1,159 s and 433 s to 4.6 s and 3.6 s, and needs-attention from 348 s to 1.3 s.
- The dashboard statistics cache now lives for an hour, and `unopim:dashboard:refresh` recomputes it on the scheduler instead of leaving the keys cold, reporting the time each aggregate took.
- The export batch supervisor derives its timeout from the size of the export, capped at a day so a large catalog cannot produce a timeout that disables stuck-job detection.
- The Elasticsearch export cursor asks for the total hit count once per cursor instead of once per page.
- A rejected media path now reports which file was rejected and why, instead of reporting a path-prefix violation as an unsupported extension.
- The installation wizard offers the optional connector packages by default, `INSTALLER_OPTIONAL_PACKAGES` having changed from off to on, and no longer lists the Bagisto connector.

## Technical Improvements

- Measurement import, export and normalisation moved into the core data-transfer classes. They were previously four subclasses bound over the core ones in the container, where any other package binding the same class silently won and the loser's columns disappeared without an error. Runtime behaviour is unchanged.
- `DatabaseDriverCoverageTest` fails the build when a file under `packages/` branches on the `mysql` driver without naming `mariadb`, the failure mode that let eleven MariaDB defects accumulate unnoticed.
- The `Log` facade is imported explicitly rather than resolved through the root alias, which PHPStan 2.2.9 no longer resolves, and a swallowed configuration error is logged at error level with its exception context.
- CI records the test-impact-analysis baseline in per-suite chunks and reports how a recording ended, runs the suites against `3.0`, and routes major dependency bumps to `master` so `3.0` receives only minor and patch updates.

## BC Breaks

### Classes

- Removed `Webkul\Measurement\Helpers\Exporters\ProductExporter`, `Webkul\Measurement\Helpers\Importers\FieldProcessor`, `Webkul\Measurement\Helpers\Importers\Product\Importer` and `Webkul\Measurement\Normalizer\ProductAttributeValuesNormalizer`, along with the container bindings that installed them. Their behaviour now lives in the `Webkul\DataTransfer` and `Webkul\Product` classes they used to override — extend those instead.

### Database

- Dropped the `section` column from `association_type_fields`. The form control that set it was removed, so every row held the default and nothing read it; reversing the migration restores the default rather than any stored placement.

### Translations

- The invalid measurement unit message moved from `measurement::app.importers.products.validation.invalid-unit` to `data_transfer::app.importers.products.validation.invalid-unit`, carried over verbatim in all 33 locales.

# 3.0.0 — July 31st, 2026

## Bug fixes

- Fixed the Docker installation failing on a fresh clone, where the bind-mounted checkout shadowed the vendor directory baked into the image and the entrypoint called Artisan before installing dependencies, leaving PHP-FPM restarting on a missing autoloader and the rest of the stack waiting behind it.
- Fixed the pre-built image stack serving nothing: it fronted the Apache application image with an Nginx container proxying FastCGI to a port nothing listened on, mounted a volume over the application that prevented a new image tag from ever replacing the code, and required files its own quick start never downloaded.
- Removed the committed OAuth signing keys and added automatic generation of a unique 4096-bit key pair for every installation.
- Protected Magic AI connection testing and model discovery with ACL checks and public-address validation, blocking unauthenticated requests and SSRF to private, loopback, link-local, and metadata endpoints.
- Prevented populated installations from rewriting environment or database configuration when installation markers are missing, and made `public/install.php` inert after installation.
- Ensured unauthenticated REST requests return a JSON `401` response even when the client omits the `Accept: application/json` header.
- Sanitized WYSIWYG values on every admin persistence path for products, variants, categories, and attribute defaults, closing stored-XSS paths while retaining the MIT-licensed TinyMCE release.
- Prevented the image-cache endpoint from resolving files outside the configured media roots.
- Removed password hashes, API tokens, remember tokens, and recovery tokens from administrator audit history and scrubbed existing credential-only audit records.
- Enforced missing permissions on existing Magic AI connection/configuration, product quick-export, and import/export profile actions.
- Fixed sidebar fly-outs closing before submenu items could be selected.
- Fixed whitespace-only password acceptance and kept masked configuration passwords unchanged when unrelated settings are saved.
- Fixed user status updates ignoring the submitted value and restricted role assignment to roles the current administrator may assign.
- Fixed role validation and missing User Management ACL labels.
- Fixed Magic AI active-platform selection, setup-banner refresh, target-locale persistence, prompt entity labels, and prompt action permissions.
- Fixed duplicated form-control and select-handler IDs, multiselect overflow, dropdown placement, and case-insensitive option searching.
- Fixed category-field validation rules being coupled incorrectly, create-modal state, editability flags, and name handling.
- Fixed attribute-family drag assignment duplicating unsaved attributes.
- Fixed family saves that removed an attribute still used as a variant axis.
- Fixed family cloning timing out on large mappings.
- Fixed product option values being indexed with inconsistent scalar types.
- Fixed product media clones pointing at the source product's path.
- Fixed copied/imported media resolving to directories when the incoming value is empty.
- Fixed bulk edit omitting file attributes and shared media previews.
- Fixed export/import transactions committing from `finally` after failures.
- Fixed temporary export files creating directories on the wrong storage disk.
- Fixed fileless import jobs failing when re-run.
- Fixed export filenames ignoring the configured date format and administrator timezone.
- Fixed import/export edit actions being visible without permission.
- Fixed PostgreSQL compatibility across installation, boolean values, JSON queries, upserts, search filters, and table prefixes.
- Fixed notification mail jobs receiving the wrong template-data shape.
- Fixed core configuration values becoming stale with file/database cache stores.
- Fixed theme service state leaking between requests under Octane.
- Fixed Passport token TTL values freezing at long-running worker boot.
- Fixed Elasticsearch index prefixes bypassing configuration cache.
- Fixed notification enablement bypassing configuration cache.
- Fixed installer product images being seeded to the wrong location.
- Fixed product import observers remaining disabled for later work in long-running queue/Octane processes.
- Fixed duplicate SKU validation errors being attached to a hidden field instead of the visible product identifier field.
- Fixed REST category creation accepting a missing, invalid, or duplicate category code.
- Fixed the final-administrator self-delete path not returning a response.
- Fixed invalid category-media uploads not returning a JSON validation error.
- Fixed AI Agent history presenters extending a missing base presenter.

## New features

- Added a dark admin theme with manual light/dark selection and automatic browser-theme detection when no preference has been saved.
- Made the left navigation collapsed by default for users without a saved preference, while preserving each user's later choice.
- Added Remember Me to the redesigned admin login page.
- Added SPA-style AJAX navigation and form submission throughout the admin so users can move between pages and save changes without full-page reloads while retaining browser history.
- Added centralized dirty-state tracking across admin edit forms. A global Save/Discard bar appears only after a change, identifies unsaved sections, restores the original state on discard, and warns before navigation.
- Added locale-aware quick creation for attributes, attribute groups, category fields, attribute families, and association types; the name or label uses the user's catalog locale and generates an editable code automatically.
- Added cross-page “select all matching records” support to DataGrids and mass actions, with bounded server-side ID resolution.
- Added configurable association types with localized labels, status and position controls, custom text/boolean link fields, per-locale values, validation rules, ACL-aware CRUD, DataGrid actions, and protected default association types.
- Added normalized product-association storage with a backward-compatible legacy JSON backfill and dual-write path, preserving existing callers while supporting rich per-link data.
- Added configurable associations to the redesigned product-edit drawer, REST product endpoints, dedicated import/export jobs, and normal product imports/exports.
- Added a responsive product-edit section drawer for categories, associations, passport data, counts, dirty-state tracking, and unsaved-change protection.
- Added two-level attribute-family variant structures with configurable axes, inherited product values, variant-group products, family editors, variant creation, and extensible resolver contracts.
- Added `unopim:variants:strip-redundant` and `unopim:variants:resync` commands for migrating and rebuilding variant trees.
- Added per-user catalog locale and default channel settings, used consistently by account settings, product editing, API behavior, and background work.
- Added product-grid filters for categories, completeness, creation/update dates, product properties, and attribute values, with type-specific operators across database and Elasticsearch grids.
- Added saved product-grid views so users can store and reuse column and filter combinations.
- Added a complete Measurement module with measurement families, units, conversions, precision and decimal strategies, validation, admin pages, ACL, REST endpoints, and `measurement:recalculate`.
- Added a generic Publication framework with config-registered publication types, append-only per-locale versions, dedicated publishing jobs, preview, republish, withdraw, reinstate, redact, public rendering, ETags, tombstones, view analytics, QR carriers, and private document delivery.
- Added enable/disable-controlled Digital Product Passports with product panels, bulk publish actions, admin previews, version history, public cookie-free passport pages, GS1 Digital Link aliases, GTIN validation, auto-publishing, REST lifecycle actions, and feature/channel controls.
- Added admin-editable passport templates that bind to product families and define localized sections, fields, access tiers, required fields, identifier roles, attribute sources, fixed localized values, immutable publication versions, safe private documents, redaction, checksums, concurrency protection, and channel kill switches.
- Added idempotent ESPR and EU Battery Regulation passport presets through `unopim:passport:install-preset`.
- Added a config-driven System Settings hub for appearance, SMTP, IP-restricted debugging, Microsoft SSO, measurement precision, publications, and Product Passport configuration, with live search, ACL-filtered sections, and package extension hooks.
- Added Appearance settings for changing the admin logo and favicon through drag-and-drop media controls.
- Added a System Information page covering the application, server, database, services, and installed packages.
- Added Microsoft SSO for admin authentication with an extensible provider contract, verified tenant domains, allowed-tenant checks, state validation, persisted provider identities, and redirect-URI guidance.
- Added automatic least-privilege robot users for API integrations, blocked their panel login/user-list visibility, migrated existing integrations safely, and added one-time credential reveal, copy controls, and password regeneration.
- Replaced the single webhook configuration with a multi-webhook module supporting multiple URLs, event subscriptions, HMAC delivery, quick creation, scoped delivery logs, ACL controls, legacy-settings migration, and `webhook:logs:prune`.
- Added REST `PATCH` and `DELETE` operations for attributes, attribute groups, attribute families, and category fields, plus `DELETE` operations for attribute and category-field options.
- Added REST create, update, and delete operations for locales, channels, and currencies, including the same in-use and default-record guards as the admin.
- Added REST read/delete operations for scoped product media, category media, and swatch media.
- Added REST Digital Product Passport listing/read, publish, withdraw, reinstate, and redact operations.
- Added Admin API delta synchronization with created/updated date filters, `search_after` cursor pagination, versioned structure caches, ETags, and conditional requests.
- Added import/export jobs for attributes, category fields, configurable associations, attribute groups, attribute families, attribute options, locales, channels, currencies, roles, and users, including localized values and sample files.
- Added product-export filters for channels, locales, currencies, attributes, attribute families, status, completeness, last-N-days/since-last-export/between-date conditions, categories, identifiers, and attribute-value conditions.
- Added product quick export and asynchronous product mass actions for large selections.
- Added a native category tree browser with tree/list presentation, lazy branches, parent reassignment, root promotion, and DataGrid filter integration.
- Added lazy product attribute-group loading with a persistent group sidebar, pagination, unsaved-switch guards, and on-demand field endpoints for large families.
- Added an extensible Resource CRUD kit with base controllers and reusable DataGrid/edit components for package developers.
- Added AJAX password-recovery and reset flows, updated reset-password emails, and modern accessible toast notifications.
- Added an admin Gravatar integration with per-user opt-out and cached avatar proxying.
- Added application-key rotation support through `APP_PREVIOUS_KEYS`.
- Added an AI product-embedding indexing command and channel-aware AI memory/token accounting.
- Added a PostgreSQL Docker profile, shared database wait helper, database-selectable container startup, and production-safe defaults.

## Improvements

- Updated Magic AI to the latest Laravel AI package and improved platform validation, model discovery, target-locale handling, prompts, feedback, and setup guidance.
- Updated account and user editing so password confirmation is required only when changing a password, not when updating non-sensitive profile information.
- Improved existing DataGrid filters with case-insensitive search, active-filter chips, and stable Apply/Clear actions.
- Improved product DataGrid and product-edit performance for large catalogs through bounded queries, lazy attribute groups, reduced filter fan-out, and asynchronous mass actions.
- Improved category pages and product category selection with clearer hierarchy summaries, searchable parent selection, and redesigned navigation.
- Improved Webhook logs with endpoint/event context, payload inspection, access control, filtering, and retention cleanup.
- Improved deployment security with configurable OAuth and REST API rate limits, configurable CORS origins and methods, trusted-host protection, and application debugging disabled by default in production Docker environments.

## Technical Improvements

- Upgraded the application to Laravel 13 and modernized the codebase for PHP 8.4.1, typed framework contracts, current middleware conventions, and Octane-safe scoped services.
- Added PHPStan/Larastan, Rector, Pest impact analysis, parallel test databases, MySQL/PostgreSQL/Elasticsearch coverage, and dedicated static-analysis workflows.
- Rebuilt the Admin API and REST test suite with independent Playwright fixtures and shared integration bootstrapping.
- Replaced offset pagination with keyset pagination for large product exports and completeness collection.
- Added hot-path indexes for products, completeness, attribute-family mappings, and lookup-heavy catalog relations.
- Reduced product export complexity at multi-million-product scale and normalized Elasticsearch date bounds to ISO-8601 UTC.
- Queued product mass delete/status changes above a configurable threshold instead of blocking admin requests.
- Bounded Elasticsearch bulk indexing requests and isolated query-builder state to prevent concurrent filter leakage.
- Removed repeated product queries from bulk updates and eliminated N+1 queries in existing family, variant-axis, product, and user workflows.
- Rebuilt completeness dashboard calculations with grouped aggregates.
- Limited export-filter, attribute-option, category-tree, and product-edit payloads with search and pagination.
- Added dashboard cache invalidation for category and configuration changes and made core configuration reads consistent on non-tag cache drivers.
- Added a centralized, configurable password policy shared by server validation and client-side forms.
- Added localized, responsive admin primitives for page headers, breadcrumbs, settings pages, DataGrids, media, modals, tabs, accordions, drawers, and form controls.
- Self-hosted TinyMCE and Inter assets so admin and installer screens work without runtime CDN access.
- Added unique, label-compatible DOM IDs to all form controls and handlers, including repeated controls rendered in modals.
- Improved dark-mode contrast, focus rings, locale chips, validation messages, filter counters, empty states, sticky controls, and responsive drawers.
- Improved product exports with active-currency expansion and per-currency price conditions.
- Improved existing integration, Magic AI, system-prompt, data-transfer, user, role, category, family, and product screens with consistent AJAX navigation and global save behavior.
- Improved installer support for PostgreSQL, database prefixes, Canadian locales, CAD, searchable locale/currency selection, secure generated administrators, and database engine selection.
- Improved Docker entrypoints with a shared readiness probe, PHP development settings, safer production defaults, and native PostgreSQL support.
- Localized every new user-facing capability across all supported locales.
- Added configuration-cache-safe notification, Elasticsearch, trusted-proxy, and token-TTL handling.
- Added public API deprecation headers to the legacy misspelled `configrable-products` alias while keeping it operational.
- Improved channel activation so enabled locales and dependent channel state stay synchronized.
- Improved import-triggered product events so create/update webhooks are delivered consistently for imported records.
- Improved product family cloning by copying attribute mappings in set-based database operations.
- Improved admin theme compilation so package and extension views are scanned for Tailwind classes.
- Removed obsolete generated assets, screenshots, debug scripts, and dead package references from the repository.

### Classes

- Added `Webkul\Admin\Contracts\SsoProvider` for pluggable admin SSO drivers.
- Added `Webkul\Product\Contracts\VariantValueResolver`, `VariantStructurePlanner`, and `VariantPlacementSuggester` for extensible variant inheritance and placement.
- Added `Webkul\Publication\Contracts\PayloadBuilder`, `Webkul\Publication\Contracts\PublicationGate`, and `Webkul\Publication\Registry\PublicationTypeRegistry` for custom publication types.
- Added `Webkul\Resource\Http\Controllers\AbstractResourceController` and `Webkul\Resource\Contracts\ResourceInterface` for low-code package CRUD.
- Added `Webkul\Admin\SystemSettings` as the config-driven extension point for package-owned settings.
- Added contracts, repositories, proxies, and events for configurable associations, measurements, publications, passport templates, saved grid views, and webhooks.

## BC Breaks

> Upgrading an existing installation? Follow [UPGRADE.md](UPGRADE.md). It covers
> what to do about each break below, and `php artisan unopim:upgrade --dry-run`
> reports which of them apply to your installation before you book downtime.

- **Runtime requirement:** PHP `8.4.1` or newer is required. A `v2.1.6` server running PHP 8.3 must be upgraded before installing this release.
- **Framework compatibility:** Laravel 12 was replaced by Laravel 13, upgrading its framework dependencies, including Symfony 8 components. Custom packages must update overridden method signatures, middleware references, service-provider behavior, and typed contracts for the new framework.
- **Dependency compatibility:** major upgrades include `intervention/image` 4, `kalnoy/nestedset` 7, `laravel/passport` 13, `laravel/tinker` 3, `predis/predis` 3, `prettus/l5-repository` 4, Pest 5, and PHPUnit 13. Custom package constraints and direct use of those libraries must be updated.
- **Required database upgrade:** run the release migrations before serving traffic. They add the association, variant-structure, measurement, publication, passport-template, saved-view, webhook, catalog-scope, SSO, and robot-user schemas, migrate existing associations/integrations, and create indexes on large catalog tables. Plan maintenance time for large databases.
- **OAuth tokens and signing keys:** the shared signing keys from `v2.1.6` are no longer distributed. Each installation generates its own key pair when none exists. Replacing the old pair invalidates existing access and refresh tokens, so API clients must authenticate again.
- **API integration ownership:** integration creation no longer accepts `admin_id`. Existing integrations are migrated to dedicated robot users; custom clients or extensions that submit/read the assigned administrator must adopt the robot credentials workflow.
- **Variant value storage:** newly created variant children no longer copy inherited parent values into their raw `products.values` JSON. Extensions that read that column directly must use `Product::resolvedValues()` or the `VariantValueResolver` contract to obtain effective values.

### Codebase

- **Attribute-group URLs:** hardcoded admin URLs must change from `catalog/attributegroups/*` to `catalog/attribute-groups/*`.
- **Attribute-family URLs and screens:** hardcoded admin URLs must change from `catalog/families/*` to `catalog/attribute-families/*`. The standalone `admin.catalog.families.create` and `admin.catalog.families.copy` pages/routes were removed in favor of the modal/scaffold workflow.
- **Data Transfer URLs:** hardcoded URLs must change from `settings/data-transfer/*` to `data-transfer/*`; tracker URLs also move from `tracker/*` to `job-tracker/*`.
- **Integration URLs:** hardcoded integration URLs must change from `integrations/api-keys/*` to `configuration/integrations/*`.
- **System Settings URLs:** the legacy combined settings page was replaced by the hub at `configuration/system-settings`, with editors under `configuration/system/{key}`. Extensions linking to the old combined page must update their routes.
- **Admin UI extensions and E2E tests:** edit forms now use AJAX navigation and a global unsaved-changes save bar. Extensions or browser tests that depend on full-page reloads, old per-form save buttons, or previous DOM IDs/selectors must be updated.
- **Docker database default:** new Docker environments default to PostgreSQL. Existing `v2.1.6` Docker installations must keep their current `COMPOSE_PROFILES`, `DB_CONNECTION`, host, and port values; changing the profile does not migrate MySQL data to PostgreSQL.
- **Docker Compose file layout:** `compose.yaml` now runs UnoPim from the published images and needs no `.env`, while the stack that builds from a checkout moved to `compose.dev.yaml` (`compose.dev.apache.yaml` for Apache, `compose.mysql.yaml` for MySQL on the image stack). A bare `docker compose up` in a clone therefore resolves the image stack rather than building. `docker-compose.yml` and `docker-compose.hub.yml` remain as thin includes of the new files. Service topology in `compose.yaml` is pinned rather than read from the environment, so a Laravel `.env` in the project directory can no longer redirect the containers at a host database.
- **Deprecated REST alias:** `configrable-products` still works for this release but now returns deprecation and successor headers. Clients should move to `configurable-products` before the alias is removed in a future release.

### Classes

- Removed `Webkul\Admin\Helpers\Reporting`, `Webkul\Admin\Http\Resources\AttributeResource`, `Webkul\Admin\Http\Resources\AttributeOptionResource`, and `Webkul\Admin\Listeners\Base`.
- Removed `Webkul\Theme\Providers\ModuleServiceProvider` and `Webkul\Theme\Repositories\ThemeCustomizationRepository`.
- Removed the old webhook `WebhookSettingsController` and `SettingsRepository`; extensions must use the multi-webhook model and repository.
- Removed obsolete Admin Blade components including `media.file`, `media.videos`, and `select.multiselect`.

### Services

- Removed `spatie/laravel-responsecache`, `config/responsecache.php`, and the obsolete `Webkul\FPC` provider, listeners, and hasher. `RESPONSE_CACHE_ENABLED` no longer has an effect.
- Removed the nonexistent `Webkul\Inventory` Composer namespace and remaining configurable-product inventory wiring; extensions must not reference them.
