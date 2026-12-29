/**
 * End-to-end run of the passport feature against the EU battery passport, the
 * first product group the regulation actually mandates (Reg. 2023/1542): build a
 * template, bind the family, source fields from the attributes the merchant
 * already maintains, publish, and read the public page back — including the tier
 * split that keeps dismantling and conformity data out of the consumer view.
 *
 * Fixture: scripts/seed-passport-template-e2e.php (idempotent).
 */
const { closeDropdown } = require('../../utils/helpers');
const { execFileSync } = require('child_process');

const { test, expect } = require('@playwright/test');

const CONTAINER = process.env.PASSPORT_E2E_CONTAINER || 'unopim-assoc-unopim-fpm-1';

const TEMPLATE_CODE = `battery_e2e_${Date.now().toString(36)}`;

const MAIN_SECTION = 'Battery Data';
const CHEMISTRY_SECTION = 'Cell Chemistry';

const CONSUMER_FIELD = { label: 'Rated Capacity', attribute: 'Rated Capacity', value: '78 kWh', section: MAIN_SECTION };
const CHEMISTRY_FIELD = { label: 'Battery Chemistry', attribute: 'Battery Chemistry', value: 'Li-ion NMC 811', section: CHEMISTRY_SECTION };
const OPERATOR_FIELD = { label: 'Dismantling Instructions', attribute: 'Dismantling Instructions', section: MAIN_SECTION };
const AUTHORITY_FIELD = { label: 'EU Declaration of Conformity', attribute: 'EU Declaration of Conformity', section: MAIN_SECTION };

let fixture;
let templateUrl;

/**
 * The AI agent shell (`.ap-shell`) can open by default and, being a fixed overlay,
 * sits above whatever the test is trying to reach — hiding it with an injected
 * stylesheet races the app's own styles, and it is `v-if`-gated so a client-side
 * "hide" can still leave it intercepting clicks underneath. Closing it for real
 * via its own Close button is the only interaction that reliably removes it.
 */
async function closeAgentShell(page) {
  const closeBtn = page.locator('.ap-shell').getByRole('button', { name: 'Close', exact: true });

  if (await closeBtn.isVisible({ timeout: 2000 }).catch(() => false)) {
    await closeBtn.click().catch(() => {});
  }

  await page.evaluate(() => {
    document.querySelectorAll('.ap-shell').forEach((el) => {
      el.style.setProperty('display', 'none', 'important');
    });
  }).catch(() => {});
}

/**
 * A `php artisan`/plain-`php` CLI process reads `.env` fresh on every boot, but the
 * already-running server this suite drives via BASE_URL may have been started with
 * DB_* env vars overriding a `.env` that has since drifted (shared checkout, other
 * suites editing it) — dotenv never overwrites an already-set process env var, so
 * the server keeps the database/prefix it booted with regardless. Without matching
 * overrides here, the seed script would write to whatever `.env` currently says
 * and the browser-driven test would never see the fixture it just created.
 */
const LOCAL_DB_ENV = process.env.PASSPORT_E2E_LOCAL === '1'
  ? {
    ...(process.env.PASSPORT_E2E_DB_DATABASE ? { DB_DATABASE: process.env.PASSPORT_E2E_DB_DATABASE } : {}),
    ...(process.env.PASSPORT_E2E_DB_PREFIX !== undefined ? { DB_PREFIX: process.env.PASSPORT_E2E_DB_PREFIX } : {}),
  }
  : {};

/** Dev envs run the app in docker; CI runs it on the host (PASSPORT_E2E_LOCAL=1). */
function inContainer(args) {
  if (process.env.PASSPORT_E2E_LOCAL === '1') {
    return execFileSync(args[0], args.slice(1), {
      cwd: `${__dirname}/../../../..`,
      encoding: 'utf-8',
      timeout: 600_000,
      env: { ...process.env, ...LOCAL_DB_ENV },
    });
  }

  const command = args[0] === 'php'
    ? ['php', '-d', 'auto_prepend_file=tests/bootstrap.php', ...args.slice(1)]
    : args;

  return execFileSync('docker', ['exec', '-w', '/var/www/html', CONTAINER, ...command], {
    encoding: 'utf-8',
    timeout: 600_000,
  });
}

/**
 * A bare `php script.php` run (no Artisan command runner) prints whatever
 * PHP deprecations/warnings the boot triggers straight onto the same stdout
 * stream as our payload — CI's `display_errors=on` surfaces these where a
 * locally-muted `error_reporting` doesn't, so "the last line is the JSON"
 * isn't a safe assumption. The seed script wraps its payload in delimiters
 * so it can be pulled out regardless of what else lands on stdout.
 */
function seed() {
  const output = inContainer(['php', 'tests/e2e-pw/scripts/seed-passport-template-e2e.php']);

  const match = output.match(/<<<SEED_JSON>>>\s*([\s\S]*?)\s*<<<END_SEED_JSON>>>/);

  if (!match) {
    throw new Error(`seed-passport-template-e2e.php produced no parseable payload. Raw output:\n${output}`);
  }

  return JSON.parse(match[1]);
}

/** The picker is a vue-multiselect; its searchbox shares the field name, so commit through the hidden input. */
async function pickInMultiselect(scope, hiddenName, optionLabel) {
  const hidden = scope.locator(`input[type="hidden"][name="${hiddenName}"]`).first();

  await hidden.waitFor({ state: 'attached' });

  const control = hidden.locator('xpath=parent::*').locator('.multiselect').first();

  for (let attempt = 0; attempt < 3; attempt++) {
    await control.click();

    const search = control.locator('input.multiselect__input');

    if (await search.count()) {
      await search.fill(optionLabel.slice(0, 12));
    }

    const option = control.locator('.multiselect__content-wrapper li, .multiselect__element')
      .filter({ hasText: optionLabel })
      .first();

    await option.click({ timeout: 8_000 }).catch(() => {});

    if (await hidden.inputValue().catch(() => '')) {
      await closeDropdown(scope.page?.() ?? scope);

      return;
    }
  }

  throw new Error(`multiselect "${hiddenName}" never committed "${optionLabel}"`);
}

async function selectByLabel(modal, name, optionLabel) {
  await pickInMultiselect(modal, name, optionLabel);
}

/**
 * Both saves in this suite raise the same "updated successfully" flash, so
 * asserting on that text can match the previous save's flash and let the test
 * move on while the current update is still in flight. The response is the only
 * signal tied to the save being asserted, and the admin form posts with a
 * spoofed `_method=PUT`, so match the route rather than the verb. A
 * `redirect_url` in the payload then swaps `#app` through the SPA navigation
 * layer, which fires no load event — wait for its own success event instead.
 */
async function saveTemplate(page) {
  await page.evaluate(() => {
    window.__navigated = false;

    document.addEventListener('unopim:navigate:success', () => {
      window.__navigated = true;
    }, { once: true });
  });

  const [response] = await Promise.all([
    page.waitForResponse((res) => res.request().method() === 'POST'
      && /\/admin\/catalog\/passports\/templates\/\d+$/.test(new URL(res.url()).pathname)),
    page.getByRole('button', { name: /^Save changes$/ }).click(),
  ]);

  expect(response.ok()).toBeTruthy();

  const payload = await response.json().catch(() => ({}));

  if (payload.redirect_url) {
    await expect.poll(
      () => page.evaluate(() => window.__navigated === true),
      { timeout: 15_000 },
    ).toBe(true);
  }
}

async function openFieldModal(page) {
  await page.getByRole('button', { name: 'Add Field' }).click();

  const modal = page.locator('input[name="draft_field_name"]').locator('xpath=ancestor::*[self::div][3]');

  await page.locator('input[name="draft_field_name"]').waitFor();

  return modal;
}

test.describe.serial('EU battery Digital Product Passport', { tag: '@global-state' }, () => {
  test.beforeAll(() => {
    fixture = seed();

    inContainer([
      'php', 'artisan', 'tinker', '--execute',
      "\\Webkul\\ProductPassport\\Models\\PassportTemplateProxy::modelClass()::where('code', 'like', 'battery_e2e_%')->get()->each->delete();",
    ]);

    inContainer([
      'php', 'artisan', 'tinker', '--execute',
      "\\Webkul\\Core\\Models\\CoreConfig::updateOrCreate(['code' => 'general.magic_ai.agentic_pim.open_by_default'], ['value' => '0']);",
    ]);

    inContainer(['php', 'artisan', 'view:clear']);
  });

  /**
   * Dev builds render the Debugbar and the AI agent shell over the page; both
   * swallow clicks. A single injected stylesheet races the app's own styles
   * (whichever attaches last wins a same-specificity, same-!important tie), so
   * a MutationObserver re-asserts the hide on every DOM mutation instead of
   * relying on load order.
   */
  test.beforeEach(async ({ page }) => {
    await page.addInitScript(() => {
      const hide = () => {
        document.querySelectorAll('.ap-shell, .phpdebugbar, .phpdebugbar-open-handler').forEach((el) => {
          el.style.setProperty('display', 'none', 'important');
        });
      };

      const start = () => {
        hide();
        new MutationObserver(hide).observe(document.documentElement, { childList: true, subtree: true });
      };

      if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
      } else {
        start();
      }
    });
  });

  test('templates listing ships the ESPR preset', async ({ page }) => {
    await page.goto('/admin/catalog/passports/templates');
    await closeAgentShell(page);

    await expect(page.getByRole('heading', { name: 'Passport Templates' })).toBeVisible();

    await expect(page.getByText('espr_general', { exact: true })).toBeVisible();
  });

  test('a battery template is created from the listing modal', async ({ page }) => {
    await page.goto('/admin/catalog/passports/templates');
    await closeAgentShell(page);

    await page.getByRole('button', { name: 'Create Template' }).click();

    await page.locator('input[name$="[name]"]').first().fill('EU Battery Passport');

    await page.locator('input[name="code"]').fill(TEMPLATE_CODE);

    await Promise.all([
      page.waitForURL(/\/templates\/\d+\/edit$/),
      page.getByRole('button', { name: 'Save Template' }).click(),
    ]);

    templateUrl = new URL(page.url()).pathname;

    await expect(page.getByRole('heading', { name: 'Edit Passport Template' })).toBeVisible();
  });

  test('the family, two sections and four tiered fields are configured', async ({ page }) => {
    await page.goto(templateUrl);
    await closeAgentShell(page);

    await pickInMultiselect(page, 'families', fixture.family_name);
    await page.locator('label[for="is_enabled"]').click();

    await saveTemplate(page);

    await closeAgentShell(page);

    await expect(page.getByRole('button', { name: 'Add Section' })).toBeEnabled();

    for (const section of [MAIN_SECTION, CHEMISTRY_SECTION]) {
      await page.getByRole('button', { name: 'Add Section' }).click();
      await closeAgentShell(page);

      await page.locator('input[name="draft_section_name"]').fill(section);

      await page.getByRole('button', { name: 'Done' }).click();

      await expect(page.getByRole('cell', { name: section })).toBeVisible();
    }

    for (const field of [CONSUMER_FIELD, CHEMISTRY_FIELD, OPERATOR_FIELD, AUTHORITY_FIELD]) {
      await closeAgentShell(page);
      const modal = await openFieldModal(page);

      await page.locator('input[name="draft_field_name"]').fill(field.label);

      await selectByLabel(modal, 'draft_field_section', field.section);

      await selectByLabel(modal, 'draft_field_attribute', field.attribute);

      if (field === OPERATOR_FIELD) {
        await selectByLabel(modal, 'draft_field_tier', 'Operator');
      }

      if (field === AUTHORITY_FIELD) {
        await selectByLabel(modal, 'draft_field_tier', 'Authority');
      }

      if (field === CONSUMER_FIELD) {
        await page.locator('input[name="draft_field_required"]').check({ force: true });
      }

      await page.getByRole('button', { name: 'Done' }).click();
      await page.locator('input[name="draft_field_name"]').waitFor({ state: 'detached', timeout: 10000 }).catch(() => {});

      await expect(page.getByRole('cell', { name: field.label, exact: true }).first()).toBeVisible();
    }

    await closeAgentShell(page);

    await saveTemplate(page);
  });

  test('the saved template reports every required field as sourced', async ({ page }) => {
    await page.goto(templateUrl);
    await closeAgentShell(page);

    await expect(page.getByText('1 of 1 required fields sourced')).toBeVisible();

    for (const field of [CONSUMER_FIELD, OPERATOR_FIELD, AUTHORITY_FIELD]) {
      await expect(page.getByRole('cell', { name: field.label, exact: true }).first()).toBeVisible();
    }
  });

  test('the product panel shows the battery as publishable and publishes it', async ({ page }) => {
    await page.goto(`/admin/catalog/products/edit/${fixture.product_id}`);
    await closeAgentShell(page);

    await expect(page.getByText('Digital Product Passport').first()).toBeVisible();
    await expect(page.locator('[data-requirement="dpp"]').filter({ hasText: 'Required for DPP' }).first()).toBeVisible();

    await page.locator('[role="button"]').filter({ hasText: 'Digital Product Passport' })
      .filter({ hasText: 'View' })
      .first()
      .click();

    const preview = page.locator('[data-section-id="passport"] tr[data-locale-code="en_US"] a[href*="/passport/preview"]').first();

    await expect(preview).toBeVisible();

    const previewUrl = await preview.getAttribute('href');

    /** The rendered page is a separate request, so retry the read rather than trust one snapshot. */
    await expect(async () => {
      const rendered = await page.request.get(previewUrl);

      expect(rendered.ok()).toBeTruthy();

      const body = await rendered.text();

      expect(body).toContain('Battery Data');
      expect(body).toContain(CONSUMER_FIELD.value);
    }).toPass({ timeout: 15_000 });
  });

  test('missing DPP attributes explain the blocker and disable publishing', async ({ page }) => {
    await page.goto(`/admin/catalog/products/edit/${fixture.product_id}`);
    await closeAgentShell(page);

    const capacity = page.locator('input[name="values[common][battery_rated_capacity]"]').first();

    if (await capacity.inputValue()) {
      await capacity.fill('');
      await page.getByRole('button', { name: /Save changes|Save Product/ }).last().click();
      await expect(page.getByText(/updated successfully|saved successfully/i).first()).toBeVisible();
      await page.goto(`/admin/catalog/products/edit/${fixture.product_id}`);
      await closeAgentShell(page);
    }

    await page.locator('[role="button"]').filter({ hasText: 'Digital Product Passport' })
      .filter({ hasText: 'View' })
      .first()
      .click({ force: true });

    const panel = page.locator('[data-section-id="passport"]');
    const localeRow = panel.locator('tr[data-locale-code]').first();

    await expect(localeRow.locator('.passport-publish-btn')).toBeDisabled();
    await localeRow.getByRole('button', { name: 'Missing Fields' }).click();

    const popover = page.locator('.passport-missing-fields:visible');

    await expect(popover.getByText(CONSUMER_FIELD.label, { exact: true })).toBeVisible();

    const clipping = await popover.evaluate((element) => {
      const rect = element.getBoundingClientRect();
      const clippers = [];

      for (let node = element.parentElement; node && node !== document.body; node = node.parentElement) {
        const style = getComputedStyle(node);

        if (! /auto|scroll|hidden/.test(style.overflowX + style.overflowY)) {
          continue;
        }

        const bounds = node.getBoundingClientRect();

        if (
          rect.top < bounds.top - 1
          || rect.bottom > bounds.bottom + 1
          || rect.left < bounds.left - 1
          || rect.right > bounds.right + 1
        ) {
          clippers.push(node.className);
        }
      }

      return {
        clippers,
        overflowsViewport: rect.bottom > window.innerHeight + 1 || rect.top < -1,
      };
    });

    expect(clipping.clippers).toEqual([]);
    expect(clipping.overflowsViewport).toBe(false);

    await panel.getByRole('button', { name: 'Close' }).click();
    await capacity.fill(CONSUMER_FIELD.value);
    await page.getByRole('button', { name: /Save changes|Save Product/ }).last().click();
    await expect(page.getByText(/updated successfully|saved successfully/i).first()).toBeVisible();
  });

  test('a missing field link closes the drawer and focuses the field in place', async ({ page }) => {
    await page.goto(`/admin/catalog/products/edit/${fixture.product_id}`);
    await closeAgentShell(page);

    const capacity = page.locator('input[name="values[common][battery_rated_capacity]"]').first();

    await capacity.fill('');
    await page.getByRole('button', { name: /Save changes|Save Product/ }).last().click();
    await expect(page.getByText(/updated successfully|saved successfully/i).first()).toBeVisible();
    await page.goto(`/admin/catalog/products/edit/${fixture.product_id}`);
    await closeAgentShell(page);

    const editUrl = page.url();

    await page.locator('[role="button"]').filter({ hasText: 'Digital Product Passport' })
      .filter({ hasText: 'View' })
      .first()
      .click({ force: true });

    const panel = page.locator('[data-section-id="passport"]');
    const localeRow = panel.locator('tr[data-locale-code]').first();

    await localeRow.getByRole('button', { name: 'Missing Fields' }).click();

    const fieldLink = page.locator('.passport-missing-fields:visible a[data-passport-field-link]')
      .filter({ hasText: CONSUMER_FIELD.label })
      .first();

    await expect(fieldLink).toBeVisible();
    await fieldLink.click();

    await expect(panel).toBeHidden();
    await expect(capacity).toBeFocused();
    await expect(capacity).toBeInViewport();
    expect(page.url()).toBe(editUrl);

    await capacity.fill(CONSUMER_FIELD.value);
    await page.getByRole('button', { name: /Save changes|Save Product/ }).last().click();
    await expect(page.getByText(/updated successfully|saved successfully/i).first()).toBeVisible();
  });

  test('saving the product refreshes the passport count, publish buttons and badge in place', async ({ page }) => {
    await page.goto(`/admin/catalog/products/edit/${fixture.product_id}`);
    await closeAgentShell(page);

    const capacity = page.locator('input[name="values[common][battery_rated_capacity]"]').first();
    const badge = capacity.locator('xpath=ancestor::div[.//*[@data-requirement="dpp"]][1]').locator('[data-requirement="dpp"]').first();
    const localeRow = page.locator('[data-section-id="passport"] tr[data-locale-code]').first();
    const publish = localeRow.locator('.passport-publish-btn');
    const missing = localeRow.locator('button[aria-label="Missing Fields"]');
    const save = async () => {
      await page.getByRole('button', { name: /Save changes|Save Product/ }).last().click();
      await expect(page.getByText(/updated successfully|saved successfully/i).first()).toBeVisible();
    };

    await capacity.fill('');
    await save();

    await expect(badge).toHaveClass(/bg-red-100/);
    await expect(missing).toBeAttached();
    await expect(publish).toBeDisabled();

    await capacity.fill(CONSUMER_FIELD.value);
    await save();

    await expect(badge).toHaveClass(/bg-blue-100/);
    await expect(missing).toHaveCount(0);
    await expect(publish).toBeEnabled();
  });

  test('keeps the locale table scroll inside the DPP drawer on mobile', async ({ page }) => {
    await page.setViewportSize({ width: 478, height: 860 });
    await page.goto(`/admin/catalog/products/edit/${fixture.product_id}`);
    await closeAgentShell(page);

    const passportCard = page.locator('[role="button"]').filter({ hasText: 'Digital Product Passport' })
      .filter({ hasText: 'View' })
      .first();

    await passportCard.click({ force: true });

    const panel = page.locator('[data-section-id="passport"]');
    const drawerScroll = panel.locator('.overflow-y-auto').first();
    const localeScroll = panel.locator('.passport-locales-table');

    await expect(panel).toBeVisible();
    await expect(localeScroll).toBeVisible();

    await localeScroll.locator('a[href*="/passport/preview"]').first().focus();

    const scrollState = await panel.evaluate((drawer) => {
      const outer = drawer.querySelector('.overflow-y-auto');
      const locales = drawer.querySelector('.passport-locales-table');

      return {
        drawerScrollLeft: outer.scrollLeft,
        drawerScrollWidth: outer.scrollWidth,
        drawerClientWidth: outer.clientWidth,
        localesScrollWidth: locales.scrollWidth,
        localesClientWidth: locales.clientWidth,
      };
    });

    expect(scrollState.drawerScrollLeft).toBe(0);
    expect(scrollState.drawerScrollWidth).toBe(scrollState.drawerClientWidth);
    expect(scrollState.localesScrollWidth).toBeGreaterThan(scrollState.localesClientWidth);
  });

  test('the passport card counts each published locale once without reloading', async ({ page }) => {
    let locales;
    let version = 0;

    await page.route('**/passports/publish/' + fixture.product_id, route => {
      version++;
      locales = route.request().postDataJSON().locale_ids.map(locale_id => ({ locale_id, version, published: true }));

      return route.fulfill({ json: { attempt_url: '/mock-passport-attempt' } });
    });
    await page.route('**/mock-passport-attempt', route => route.fulfill({ json: { settled: true, locales } }));

    await page.goto(`/admin/catalog/products/edit/${fixture.product_id}`);
    await closeAgentShell(page);

    const summary = page.locator('[data-passport-summary]');
    await summary.click();

    const rows = page.locator('[data-passport-version]');
    const total = fixture.locale_ids.length;
    await expect(rows).toHaveCount(total);

    const versions = await rows.allTextContents();
    const afterSingle = 1 + versions.slice(1).filter(value => Number(value) > 0).length;
    const single = page.locator('.passport-publish-btn').first();

    for (const expectedVersion of [1, 2]) {
      await single.click();
      await expect(rows.first()).toHaveText(String(expectedVersion));
      await expect(summary).toHaveText(`${afterSingle} of ${total} locales published`);
    }

    await page.locator('.passport-publish-all-btn').click();
    await expect(rows.first()).toHaveText('3');
    await expect(summary).toHaveText(`${total} of ${total} locales published`);
  });

  test('publishing exposes the consumer tier only', async ({ page }) => {
    await page.goto(`/admin/catalog/products/edit/${fixture.product_id}`);
    await closeAgentShell(page);

    await page.locator('[role="button"]').filter({ hasText: 'Digital Product Passport' })
      .filter({ hasText: 'View' })
      .first()
      .click();

    const publish = page.locator('.passport-publish-all-btn').first();

    await publish.waitFor({ state: 'visible' });

    await publish.click();

    await expect(page.getByText(/queued|published/i).first()).toBeVisible();

    /**
     * The panel's poll only confirms the publish attempt settled, not that the
     * datagrid's own query (a separate request, against `publications` joined
     * to `products`) already sees it — so the listing is polled by reloading
     * and re-searching rather than trusting a single navigation right after.
     */
    let row = page.locator('div.row').filter({ hasText: fixture.sku }).first();

    await expect(async () => {
      await page.goto('/admin/catalog/passports');
      await closeAgentShell(page);

      const searchInput = page.getByPlaceholder('Search').first();
      await searchInput.waitFor({ state: 'visible', timeout: 5_000 });
      await searchInput.fill(fixture.sku);
      await page.keyboard.press('Enter');
      await page.waitForLoadState('load');

      row = page.locator('div.row').filter({ hasText: fixture.sku }).first();

      await expect(row).toBeVisible({ timeout: 2_000 });
    }).toPass({ timeout: 30_000 });

    const rowCheckboxLabel = row.locator('label[for^="mass_action_select_record_"]').first();

    await rowCheckboxLabel.click();
    await page.getByRole('button', { name: 'Select Action' }).click();
    await expect(page.getByText('Republish selected', { exact: true })).toBeVisible();

    const url = await row.locator('p.truncate[title^="http"]').first().getAttribute('title');

    expect(url).toBeTruthy();

    const publicPage = await page.request.get(url);

    expect(publicPage.ok()).toBeTruthy();

    const body = await publicPage.text();

    expect(body).toContain(CONSUMER_FIELD.value);
    expect(body).not.toContain(OPERATOR_FIELD.label);
    expect(body).not.toContain(AUTHORITY_FIELD.label);

    await page.goto(url);

    const card = (heading) => page.locator('section.card').filter({ has: page.getByRole('heading', { name: heading, exact: true }) });

    await expect(card(MAIN_SECTION).locator('dt')).toHaveText([CONSUMER_FIELD.label]);
    await expect(card(CHEMISTRY_SECTION).locator('dt')).toHaveText([CHEMISTRY_FIELD.label]);
    await expect(page.locator('dt', { hasText: CHEMISTRY_FIELD.label })).toHaveCount(1);
  });
});
