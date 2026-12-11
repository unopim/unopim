const fs = require('fs');
const path = require('path');
const { test, expect } = require('../../utils/fixtures');
const { generateUid } = require('../../utils/helpers');
const { createEditableSimpleProduct, deleteProductBySku } = require('../../utils/product-helpers');

const LIST = '/admin/data-transfer/smart-imports';
const FIXTURE = path.resolve(__dirname, '../../../../packages/Webkul/SmartImport/tests/Fixtures/benchmark/woocommerce_products.csv');

async function waitForText(page, text, timeout = 90000) {
  await expect(async () => {
    await page.reload();
    await expect(page.getByText(text, { exact: false }).first()).toBeVisible({ timeout: 2000 });
  }).toPass({ timeout, intervals: [1000, 2000, 3000] });
}

test.describe('Smart Import review', () => {
  test('shows how each column was matched and what changes on an existing product', async ({ adminPage }) => {
    const uid = generateUid();
    const sku = `WC-BOT-${uid}`;

    await createEditableSimpleProduct(adminPage, sku, `Old Bottle ${uid}`);

    try {
      const file = fs.readFileSync(FIXTURE, 'utf8').replace('WC-BOT-1', sku);

      await adminPage.goto(LIST);
      await adminPage.getByRole('button', { name: 'Upload file' }).click();
      await adminPage.locator('input[type="file"]').setInputFiles({
        name: `woocommerce-${uid}.csv`,
        mimeType: 'text/csv',
        buffer: Buffer.from(file),
      });
      await adminPage.getByRole('button', { name: 'Upload', exact: true }).click();
      await adminPage.waitForURL(/\/admin\/data-transfer\/smart-imports\/\d+/, { timeout: 30000 });

      await waitForText(adminPage, 'Match your columns');

      await expect(adminPage.getByText('Usual name for this field').first()).toBeVisible();
      await expect(adminPage.getByText('Check this').first()).toBeVisible();

      await adminPage.getByRole('button', { name: 'Check products', exact: true }).click();

      await waitForText(adminPage, 'Changes to existing products');

      await expect(adminPage.getByRole('cell', { name: 'Name', exact: true }).first()).toBeVisible();

      await adminPage.getByRole('link', { name: /^Products \(\d+\)$/ }).click();

      await expect(adminPage.getByText(sku, { exact: true })).toBeVisible({ timeout: 30000 });
      const change = new RegExp(`Name( \\([^)]*\\))?: Old Bottle ${uid.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')} → Steel Bottle`);

      await expect(adminPage.getByText(change).first()).toBeVisible({ timeout: 30000 });
    } finally {
      await deleteProductBySku(adminPage, sku);
    }
  });
});
