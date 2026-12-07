const { test, expect } = require('@playwright/test');
const { generateUid } = require('../utils/helpers');
const { createEditableSimpleProduct, deleteProductBySku } = require('../utils/product-helpers');

/**
 * The More menu on the product edit page offers the same duplicate and delete
 * actions as the product grid row.
 */

const openMoreMenu = async (page) => {
  await page.getByTitle('More Actions').click();

  await expect(page.locator('[data-product-duplicate]')).toBeVisible();
};

test.describe('product edit more menu', () => {
  test('duplicates the product, keeps the scope, then deletes the duplicate', async ({ page }) => {
    const sku = `more-dup-${generateUid()}`;
    const id = await createEditableSimpleProduct(page, sku, `More menu ${sku}`);
    const source = `/admin/catalog/products/edit/${id}`;

    try {
      await page.goto(`${source}?channel=default&locale=en_US`);
      await page.waitForLoadState('networkidle');

      await openMoreMenu(page);

      await page.locator('[data-product-duplicate]').click();
      await page.getByRole('button', { name: 'Agree', exact: true }).click();

      await expect(page).not.toHaveURL(new RegExp(`/edit/${id}(\\?|$)`), { timeout: 20000 });
      await expect(page).toHaveURL(/channel=default/);
      await expect(page).toHaveURL(/locale=en_US/);

      await openMoreMenu(page);

      await page.locator('[data-product-delete]').click();
      await page.getByRole('button', { name: 'Delete', exact: true }).click();

      await expect(page).toHaveURL(/\/admin\/catalog\/products(\?|$)/, { timeout: 20000 });
    } finally {
      await deleteProductBySku(page, sku);
    }
  });
});
