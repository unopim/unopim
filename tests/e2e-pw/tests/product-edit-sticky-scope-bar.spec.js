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

  test('keeps the header, scope bar and side rail in view while the form scrolls', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 800 });

    await page.goto(await productEditUrl(page));
    await page.waitForLoadState('networkidle');

    const before = await box(page, '.js-sticky-scope-bar');

    await page.locator('#main-content').evaluate((main) => main.scrollTo(0, main.scrollHeight));

    await expect.poll(async () => page.locator('#main-content').evaluate((main) => main.scrollTop)).toBeGreaterThan(0);

    const header = await box(page, '.js-sticky-header');
    const bar = await box(page, '.js-sticky-scope-bar');
    const rail = await box(page, '.right-column');

    await expect(page.locator('.js-sticky-scope-bar')).toBeInViewport();
    await expect(page.locator('.js-sticky-header')).toBeInViewport();

    expect(Math.abs(bar.top - header.bottom)).toBeLessThanOrEqual(1);
    expect(bar.top).toBeLessThanOrEqual(before.top);
    expect(rail.top).toBeGreaterThanOrEqual(bar.bottom);
    expect(rail.top).toBeLessThanOrEqual(bar.bottom + 16);
  });

  test('keeps the title of the attribute group being edited under the scope bar', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 800 });

    await page.goto(await productEditUrl(page));
    await page.waitForLoadState('networkidle');

    const header = page.locator('[data-attribute-group-header]').first();

    await page.locator('[data-attribute-group]').first().evaluate((group) => {
      const main = document.getElementById('main-content');

      main.scrollTop += group.getBoundingClientRect().height / 2;
    });

    const bar = await box(page, '.js-sticky-scope-bar');

    await expect.poll(async () => (await box(page, '[data-attribute-group-header]')).top).toBeLessThanOrEqual(bar.bottom);

    expect((await box(page, '[data-attribute-group-header]')).top).toBeGreaterThanOrEqual(bar.bottom - 2);

    await expect(header).toBeInViewport();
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
