const fs = require('fs');
const path = require('path');
const { test, expect } = require('../../utils/fixtures');
const { generateUid } = require('../../utils/helpers');
const { SMART_IMPORT_LIST, waitForSmartImportText } = require('../../utils/smart-import-helpers');
const { createEditableSimpleProduct, deleteProductBySku } = require('../../utils/product-helpers');

const FIXTURE = path.resolve(__dirname, '../../../../packages/Webkul/SmartImport/tests/Fixtures/benchmark/woocommerce_products.csv');

test.describe('Smart Import review', () => {
  test('shows how each column was matched and what changes on an existing product', async ({ adminPage }) => {
    const uid = generateUid();
    const sku = `WC-BOT-${uid}`;

    await createEditableSimpleProduct(adminPage, sku, `Old Bottle ${uid}`);

    try {
      const file = fs.readFileSync(FIXTURE, 'utf8').replace('WC-BOT-1', sku);

      await adminPage.goto(SMART_IMPORT_LIST);
      await adminPage.getByRole('button', { name: 'Upload file' }).click();
      await adminPage.locator('input[type="file"]').setInputFiles({
        name: `woocommerce-${uid}.csv`,
        mimeType: 'text/csv',
        buffer: Buffer.from(file),
      });
      await adminPage.getByRole('button', { name: 'Upload', exact: true }).click();
      await adminPage.waitForURL(/\/admin\/data-transfer\/smart-imports\/\d+/, { timeout: 30000 });

      await waitForSmartImportText(adminPage, 'Match your columns');

      const form = adminPage.locator('#smart-import-form');
      const submitted = await form.evaluate(element => Object.fromEntries(new FormData(element)));
      expect(submitted.complete).toBe('1');
      expect(submitted.only_existing).toBe('0');
      expect(submitted.import_media).toBe('1');

      await expect(adminPage.getByText('Usual name for this field').first()).toBeVisible();
      await expect(adminPage.getByText('Check this').first()).toBeVisible();

      await adminPage.getByRole('button', { name: 'Check products', exact: true }).click();

      await waitForSmartImportText(adminPage, 'Changes to existing products');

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
