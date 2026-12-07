const { test, expect } = require('@playwright/test');

/**
 * The family edit page offers which attribute stands for a product as its title and image.
 */
test.describe('family product display settings', () => {
  test('offers the family text attributes as the product title', async ({ page }) => {
    const grid = await page.request.get('/admin/catalog/attribute-families', {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      params: { 'filters[code][]': 'default' },
    });

    const family = ((await grid.json()).records ?? [])[0];

    expect(family, 'The default family is missing.').toBeTruthy();

    await page.goto(`/admin/catalog/attribute-families/edit/${family.id}`);

    const card = page.locator('[data-family-product-display]');

    await expect(card).toBeVisible();
    await expect(card.locator('#title_attribute_id, [id="title_attribute_id"]').first()).toBeAttached();
    await expect(card.locator('#image_attribute_id, [id="image_attribute_id"]').first()).toBeAttached();

    await card.getByText('SKU', { exact: true }).first().click();

    await expect(page.locator('.multiselect__content-wrapper:visible').getByText('Name', { exact: true }).first()).toBeVisible();

    await page.keyboard.press('Escape');
  });
});
