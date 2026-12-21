const { test, expect } = require('@playwright/test');
const { createSimpleProductRecord, deleteProductBySku } = require('../utils/product-helpers');

/**
 * On the product edit page the title, tabs, channel and locale bar and the
 * side rail stay in view while the attribute groups scroll underneath.
 */

const createdSkus = [];

/** Create a product for the test and return its edit page path; afterEach deletes it. */
const productEditUrl = async (page) => {
  const sku = `sticky-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;

  const id = await createSimpleProductRecord(page, sku);

  createdSkus.push(sku);

  return `/admin/catalog/products/edit/${id}`;
};

const box = (page, selector) => page.locator(selector).first().evaluate((node) => {
  const rect = node.getBoundingClientRect();

  return { top: Math.round(rect.top), bottom: Math.round(rect.bottom) };
});

test.describe('product edit sticky scope bar', () => {
  test.afterEach(async ({ page }) => {
    while (createdSkus.length) {
      await deleteProductBySku(page, createdSkus.pop());
    }
  });

  test('scrolls the form and the side rail as separate panes under a fixed header and scope bar', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 800 });

    await page.goto(await productEditUrl(page));
    await page.waitForLoadState('networkidle');

    const pane = page.locator('[data-product-form-pane]');

    await expect.poll(async () => page.locator('#main-content').evaluate((main) => main.style.getPropertyValue('--product-pane-height'))).not.toBe('');

    const before = await box(page, '.js-sticky-scope-bar');

    await pane.evaluate((node) => node.scrollTo(0, node.scrollHeight));

    await expect.poll(async () => pane.evaluate((node) => node.scrollTop)).toBeGreaterThan(0);

    expect(await page.locator('#main-content').evaluate((main) => main.scrollTop)).toBe(0);

    const header = await box(page, '.js-sticky-header');
    const bar = await box(page, '.js-sticky-scope-bar');
    const rail = await box(page, '.right-column');

    expect(bar.top).toBe(before.top);
    expect(Math.abs(bar.top - header.bottom)).toBeLessThanOrEqual(1);
    expect(rail.top).toBeGreaterThanOrEqual(bar.bottom);
    expect(rail.top).toBeLessThanOrEqual(bar.bottom + 16);
    expect(await page.locator('.right-column').evaluate((node) => node.getBoundingClientRect().top)).toBe(rail.top);
  });

  test('keeps the title of the attribute group being edited at the top of the form pane', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 800 });

    await page.goto(await productEditUrl(page));
    await page.waitForLoadState('networkidle');

    const pane = page.locator('[data-product-form-pane]');

    await page.locator('[data-attribute-group]').first().evaluate((group) => {
      group.closest('[data-product-form-pane]').scrollTop += group.getBoundingClientRect().height / 2;
    });

    const top = await box(page, '[data-product-form-pane]');

    await expect.poll(async () => (await box(page, '[data-attribute-group-header]')).top).toBeLessThanOrEqual(top.top + 1);

    expect((await box(page, '[data-attribute-group-header]')).top).toBeGreaterThanOrEqual(top.top - 1);

    await expect(page.locator('[data-attribute-group-header]').first()).toBeInViewport();

    expect(await pane.evaluate((node) => node.scrollTop)).toBeGreaterThan(0);
  });

  test('keeps the side rail toggle in the scope bar and usable while the More menu is open', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 800 });

    await page.goto(await productEditUrl(page));
    await page.waitForLoadState('networkidle');

    await page.evaluate(() => window.localStorage.removeItem('unopim-side-rail'));

    const toggle = page.locator('.js-sticky-scope-bar [data-side-rail-toggle]');

    await expect(toggle).toBeVisible();

    await page.getByTitle('More Actions').click();

    await expect(page.locator('[data-product-more-menu]')).toBeVisible();

    const covered = await toggle.evaluate((node) => {
      const rect = node.getBoundingClientRect();

      return ! node.contains(document.elementFromPoint(rect.left + rect.width / 2, rect.top + rect.height / 2));
    });

    expect(covered).toBe(false);

    await page.locator('h1').first().click();

    await expect(page.locator('[data-product-more-menu]')).toHaveCount(0);

    await toggle.click();

    await expect(page.locator('.right-column')).toBeHidden();
    await expect(toggle).toHaveAttribute('aria-expanded', 'false');

    await page.reload();
    await page.waitForLoadState('networkidle');

    await expect(page.locator('.right-column')).toBeHidden();

    await page.locator('.js-sticky-scope-bar [data-side-rail-toggle]').click();

    await expect(page.locator('.right-column')).toBeVisible();
  });

  test('ends the panes above the unsaved changes bar', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 800 });

    await page.goto(await productEditUrl(page));
    await page.waitForLoadState('networkidle');

    await page.locator('#product-edit-form input[type="text"]:visible').nth(1).fill(`edited ${Date.now()}`);

    const unsavedBar = page.locator('.unsaved-bar');

    await expect(unsavedBar).toBeVisible();

    await expect.poll(async () => (await box(page, '[data-product-form-pane]')).bottom).toBeLessThanOrEqual((await box(page, '.unsaved-bar')).top);

    expect((await box(page, '.right-column')).bottom).toBeLessThanOrEqual((await box(page, '.unsaved-bar')).top);
  });

  test('falls back to one page scroll when the window is too short for two panes', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 420 });

    await page.goto(await productEditUrl(page));
    await page.waitForLoadState('networkidle');

    expect(await page.locator('#main-content').evaluate((main) => main.style.getPropertyValue('--product-pane-height'))).toBe('');
    expect(await page.locator('#main-content').evaluate((main) => main.scrollHeight > main.clientHeight)).toBe(true);
  });

  test('shows the product image beside the title', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 800 });

    await page.goto(await productEditUrl(page));
    await page.waitForLoadState('networkidle');

    const image = page.locator('[data-product-header-image]');

    await expect(image).toBeVisible();

    expect(await image.evaluate((node) => node.complete && node.naturalWidth > 0)).toBe(true);

    const title = await box(page, '[data-page-header-leading] h1');
    const thumb = await box(page, '[data-product-header-image]');

    expect(thumb.bottom).toBeGreaterThanOrEqual(title.bottom - 4);
  });

  test('previews a newly picked image beside the title before saving', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 800 });

    const sku = `header-preview-${Date.now()}`;

    const id = await createSimpleProductRecord(page, sku);

    try {
      await page.goto(`/admin/catalog/products/edit/${id}`);
      await page.waitForLoadState('networkidle');

      const input = page.locator('#product-edit-form input[type="file"][id$="_imageInput"]').first();

      await expect(input).toHaveCount(1);

      const png = Buffer.from(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFBQIAX8jx0gAAAABJRU5ErkJggg==',
        'base64'
      );

      await input.setInputFiles({ name: 'header-preview.png', mimeType: 'image/png', buffer: png });

      await expect.poll(async () => page.locator('[data-product-header-image]').getAttribute('src')).toMatch(/^data:image\/png/);
    } finally {
      await deleteProductBySku(page, sku);
    }
  });

  test('lets the side rail scroll with the page on narrow screens', async ({ page }) => {
    await page.setViewportSize({ width: 1024, height: 800 });

    await page.goto(await productEditUrl(page));
    await page.waitForLoadState('networkidle');

    const position = await page.locator('.right-column').first().evaluate((node) => getComputedStyle(node).position);

    expect(position).not.toBe('sticky');
  });
});
