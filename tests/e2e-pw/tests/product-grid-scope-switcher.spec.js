const { test, expect, HIDE_WIDGET_SCRIPT } = require('../utils/fixtures');
const { xsrfToken } = require('../utils/category-field-helpers');
const { createSimpleProductRecord, deleteProductBySku } = require('../utils/product-helpers');

/**
 * The product grid reads channel and locale specific values from the scope
 * picked in the one toolbar panel that lists both. Without a pick it falls back to the admin's default
 * channel and catalog locale, and the pick survives a reload like the filters.
 */

const GRID_URL = '/admin/catalog/products';

const SCOPE_TOGGLE = '[data-grid-scope]';

const CHANNEL_OPTION = '[data-grid-scope-channel-option]';

const LOCALE_OPTION = '[data-grid-scope-locale-option]';

const DEFAULT_CHANNEL_OPTION = `${CHANNEL_OPTION}[data-grid-scope-channel-code="default"]`;

const suffix = `${Date.now().toString(36)}${Math.random().toString(36).slice(2, 6)}`;

const CHANNEL_CODE = `e2e_scope_${suffix}`;

const SKU = `e2e-scope-${suffix}`;

const jsonHeaders = async (page) => ({
  Accept: 'application/json',
  'X-Requested-With': 'XMLHttpRequest',
  'X-XSRF-TOKEN': await xsrfToken(page.context()),
});

/** Read the ids the default channel is saved with from its edit form. */
const defaultChannelForm = async (page) => {
  const grid = await page.request.get('/admin/settings/channels', {
    headers: await jsonHeaders(page),
    params: { 'filters[code][]': 'default' },
  });

  const channel = ((await grid.json()).records ?? []).find((record) => record.code === 'default');

  await page.goto(`/admin/settings/channels/edit/${channel.id}`, { waitUntil: 'load' });

  const field = async (name) => {
    const inputs = page.locator(`input[name="${name}"]`);

    await expect.poll(async () => (await inputs.evaluateAll((nodes) => nodes.map((node) => node.value))).some(Boolean)).toBe(true);

    return (await inputs.evaluateAll((nodes) => nodes.map((node) => node.value))).find(Boolean);
  };

  return {
    root_category_id: await field('root_category_id'),
    locales: (await field('locales')).split(',').filter(Boolean),
    currencies: (await field('currencies')).split(',').filter(Boolean),
  };
};

const channelId = async (page, code) => {
  const grid = await page.request.get('/admin/settings/channels', {
    headers: await jsonHeaders(page),
    params: { 'filters[code][]': code },
  });

  return ((await grid.json()).records ?? []).find((record) => record.code === code)?.id;
};

/** Wait for the grid listing request an action triggers and return its query. */
const gridRequest = async (page, action) => {
  const request = page.waitForRequest(
    (req) => req.url().includes(GRID_URL)
      && req.url().includes('pagination')
      && req.resourceType() === 'xhr'
  );

  await action();

  return new URL((await request).url()).searchParams;
};

/** Open a page signed in with the worker's admin session. */
const withAdminPage = async (browser, storageState, callback) => {
  const context = await browser.newContext({ storageState });

  try {
    await callback(await context.newPage());
  } finally {
    await context.close();
  }
};

/** Open the scope panel unless it is already open. */
const openScope = async (page) => {
  if (! (await page.locator(CHANNEL_OPTION).first().isVisible().catch(() => false))) {
    await page.locator(SCOPE_TOGGLE).first().click();
  }

  await expect(page.locator(CHANNEL_OPTION).first()).toBeVisible();
};

const pick = async (page, option, label) => {
  await openScope(page);

  await page.locator(option, { hasText: label }).first().click();
};

const checkedLabel = async (page, option) => (await page.locator(option)
  .filter({ has: page.locator('.icon-done:not(.opacity-0)') })
  .first()
  .innerText()).trim();

const openGrid = async (page) => {
  await page.goto(GRID_URL);
  await page.waitForLoadState('networkidle');
};

test.describe('product grid channel and locale switcher', () => {
  test.describe.configure({ mode: 'serial' });

  let locales = [];

  test.beforeAll(async ({ browser, workerStorageState }) => withAdminPage(browser, workerStorageState, async (page) => {
    await page.goto(GRID_URL, { waitUntil: 'load' });

    const form = await defaultChannelForm(page);

    locales = form.locales;

    const response = await page.request.post('/admin/settings/channels/create', {
      headers: await jsonHeaders(page),
      maxRedirects: 0,
      form: {
        code: CHANNEL_CODE,
        root_category_id: form.root_category_id,
        locales: form.locales.slice(0, 1).join(','),
        currencies: form.currencies.slice(0, 1).join(','),
        'en_US[name]': `E2E Scope ${suffix}`,
      },
    });

    expect(response.status(), await response.text()).toBeLessThan(400);

    expect(await channelId(page, CHANNEL_CODE), 'The test channel was not created.').toBeTruthy();

    await createSimpleProductRecord(page, SKU);
  }));

  test.afterAll(async ({ browser, workerStorageState }) => withAdminPage(browser, workerStorageState, async (page) => {
    await page.goto(GRID_URL, { waitUntil: 'load' });

    await deleteProductBySku(page, SKU);

    const id = await channelId(page, CHANNEL_CODE);

    if (id) {
      await page.request.delete(`/admin/settings/channels/edit/${id}`, { headers: await jsonHeaders(page) });
    }
  }));

  test.beforeEach(async ({ page }) => {
    await page.addInitScript(HIDE_WIDGET_SCRIPT);

    await page.addInitScript(() => {
      if (! sessionStorage.getItem('e2e-scope-started')) {
        sessionStorage.setItem('e2e-scope-started', '1');

        localStorage.removeItem('datagrids');
      }
    });
  });

  test('asks the grid for the default scope and lists every channel', async ({ page }) => {
    const listed = await (await page.request.get(GRID_URL)).text();

    expect(listed, 'The product grid page does not list the test channel.').toContain(CHANNEL_CODE);

    const params = await gridRequest(page, () => page.goto(GRID_URL));

    expect(params.get('channel')).toBeTruthy();
    expect(params.get('locale')).toBeTruthy();

    await openScope(page);

    await expect(page.locator(CHANNEL_OPTION, { hasText: `E2E Scope ${suffix}` })).toBeVisible();
    await expect(page.locator(DEFAULT_CHANNEL_OPTION)).toBeVisible();
  });

  test('reloads the grid in the channel picked and keeps it after a reload', async ({ page }) => {
    await openGrid(page);

    const params = await gridRequest(page, () => pick(page, CHANNEL_OPTION, `E2E Scope ${suffix}`));

    expect(params.get('channel')).toBe(CHANNEL_CODE);
    await expect(page.locator(SCOPE_TOGGLE).first()).toContainText(`E2E Scope ${suffix}`);

    const reloaded = await gridRequest(page, () => page.reload());

    expect(reloaded.get('channel')).toBe(CHANNEL_CODE);
    await expect(page.locator(SCOPE_TOGGLE).first()).toContainText(`E2E Scope ${suffix}`);
  });

  test('keeps the panel open so a locale can be picked right after the channel', async ({ page }) => {
    expect(locales.length, 'The default channel needs a second locale for this test.').toBeGreaterThan(1);

    await openGrid(page);

    await gridRequest(page, () => pick(page, CHANNEL_OPTION, `E2E Scope ${suffix}`));

    await gridRequest(page, () => page.locator(DEFAULT_CHANNEL_OPTION).click());

    await expect(page.locator(LOCALE_OPTION).first()).toBeVisible();

    const current = await checkedLabel(page, LOCALE_OPTION);
    const other = (await page.locator(LOCALE_OPTION).allInnerTexts()).map((text) => text.trim()).find((text) => text !== current);

    const switched = await gridRequest(page, () => page.locator(LOCALE_OPTION, { hasText: other }).first().click());

    expect(switched.get('channel')).toBe('default');
    expect(await checkedLabel(page, LOCALE_OPTION)).toBe(other);
  });

  test('offers only the locales of the channel picked', async ({ page }) => {
    await openGrid(page);

    await gridRequest(page, () => pick(page, CHANNEL_OPTION, `E2E Scope ${suffix}`));

    await expect(page.locator(LOCALE_OPTION)).toHaveCount(1);
  });

  test('falls back to a locale of the new channel when the current one is missing', async ({ page }) => {
    expect(locales.length, 'The default channel needs a second locale for this test.').toBeGreaterThan(1);

    await openGrid(page);

    const onNewChannel = await gridRequest(page, () => pick(page, CHANNEL_OPTION, `E2E Scope ${suffix}`));

    await gridRequest(page, () => openScope(page).then(() => page.locator(DEFAULT_CHANNEL_OPTION).click()));

    const current = await checkedLabel(page, LOCALE_OPTION);
    const other = (await page.locator(LOCALE_OPTION).allInnerTexts()).map((text) => text.trim()).find((text) => text !== current);

    const switched = await gridRequest(page, () => page.locator(LOCALE_OPTION, { hasText: other }).first().click());

    const toNewChannel = await gridRequest(page, () => pick(page, CHANNEL_OPTION, `E2E Scope ${suffix}`));

    expect(toNewChannel.get('channel')).toBe(CHANNEL_CODE);
    expect(switched.get('locale')).not.toBe(onNewChannel.get('locale'));
    expect(toNewChannel.get('locale')).toBe(onNewChannel.get('locale'));
  });

  test('names the picked scope on the headers of columns that vary by it', async ({ page }) => {
    await openGrid(page);

    await gridRequest(page, () => pick(page, CHANNEL_OPTION, `E2E Scope ${suffix}`));

    const locale = await checkedLabel(page, LOCALE_OPTION);

    await expect(page.locator('[data-grid-column-scope]').first()).toBeAttached();

    const hints = await page.locator('[data-grid-column-scope]').evaluateAll((nodes) => nodes.map((node) => node.title));

    for (const hint of hints) {
      expect(hint.includes(`E2E Scope ${suffix}`) || hint.includes(locale), hint).toBe(true);
    }
  });

  test('opens a product in the channel and locale picked in the grid', async ({ page }) => {
    await openGrid(page);

    const params = await gridRequest(page, () => pick(page, CHANNEL_OPTION, `E2E Scope ${suffix}`));

    const grid = await page.request.get(GRID_URL, {
      headers: await jsonHeaders(page),
      params: { 'filters[sku][]': SKU, channel: CHANNEL_CODE, locale: params.get('locale') },
    });

    const record = ((await grid.json()).records ?? []).find((row) => row.sku === SKU);
    const edit = new URL(record.actions.find((action) => action.index === 'edit').url);

    expect(edit.searchParams.get('channel')).toBe(CHANNEL_CODE);
    expect(edit.searchParams.get('locale')).toBe(params.get('locale'));
  });

  for (const viewport of [
    { name: 'laptop', width: 1280, height: 720 },
    { name: 'tablet', width: 768, height: 1024 },
    { name: 'phone', width: 390, height: 844 },
  ]) {
    test(`keeps the scope button usable without widening the page on ${viewport.name}`, async ({ page }) => {
      await page.setViewportSize({ width: viewport.width, height: viewport.height });

      await openGrid(page);

      await expect(page.locator(SCOPE_TOGGLE).first()).toBeVisible();

      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);

      expect(overflow).toBeLessThanOrEqual(1);

      const params = await gridRequest(page, () => pick(page, CHANNEL_OPTION, `E2E Scope ${suffix}`));

      expect(params.get('channel')).toBe(CHANNEL_CODE);

      const panel = await page.locator(CHANNEL_OPTION).first().evaluate((node) => {
        const box = node.closest('ul').getBoundingClientRect();

        return { left: box.left, right: box.right };
      });

      expect(panel.left).toBeGreaterThanOrEqual(0);
      expect(panel.right).toBeLessThanOrEqual(viewport.width);
    });
  }
});
