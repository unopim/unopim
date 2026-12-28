const { test, expect } = require('../../utils/fixtures');
const { generateUid } = require('../../utils/helpers');
const { createSimpleProductRecord, deleteProductBySku } = require('../../utils/product-helpers');

test('decimal inputs require a digit and accept signed and fractional values', async ({ adminPage }) => {
  const sku = `decimal-${generateUid()}`;
  const id = await createSimpleProductRecord(adminPage, sku);

  try {
    await adminPage.goto(`/admin/catalog/products/edit/${id}`);
    const price = adminPage.locator('[id^="price_"], #price').first();
    const error = price.locator('xpath=../..').locator('p');

    for (const [invalid, valid] of [['-', '-5'], ['+', '2.5'], ['e2', '-.5'], ['.', '2.']]) {
      await price.fill(invalid);
      await expect(error).toBeVisible();
      await price.fill(valid);
      await expect(error).toBeHidden();
    }
  } finally {
    await deleteProductBySku(adminPage, sku);
  }
});
