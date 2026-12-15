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

test('publishes two reviewed updates, reports both in Job Tracker and preserves their URL keys', async ({ adminPage }) => {
  test.setTimeout(240000);
  const { uploadSmartImport } = require('../../utils/smart-import-helpers');
  const uid = generateUid();
  const products = [];

  try {
    for (const suffix of ['a', 'b']) {
      const sku = `SI-UPDATE-${uid}-${suffix}`;
      const id = await createEditableSimpleProduct(adminPage, sku, `Old ${suffix}`);
      products.push({ sku, id, name: `Updated ${suffix} ${uid}` });
    }

    const header = `SKU,Name,Batch ${uid}`;
    const csv = [header, ...products.map(({ sku, name }) => `${sku},${name},test`)].join('\n');
    await uploadSmartImport(adminPage, { name: `updates-${uid}.csv`, mimeType: 'text/csv', buffer: Buffer.from(csv) });
    await waitForSmartImportText(adminPage, 'Match your columns');
    await adminPage.getByRole('button', { name: 'Check products', exact: true }).click();
    await waitForSmartImportText(adminPage, 'Changes to existing products');
    await adminPage.getByRole('button', { name: 'Import 2 products' }).click();
    await adminPage.getByRole('button', { name: 'Agree', exact: true }).click();
    await waitForSmartImportText(adminPage, 'Completed', 180000);

    await adminPage.getByRole('link', { name: 'Open Job Tracker', exact: true }).click();
    await expect(adminPage).toHaveURL(/\/admin\/data-transfer\/job-tracker\/track\/\d+/);
    await expect(adminPage.getByText('Records Updated', { exact: true }).locator('..').locator('p').last()).toHaveText('2');
    await expect(adminPage.getByText('Records Created', { exact: true }).locator('..').locator('p').last()).toHaveText('0');

    for (const { id, sku, name } of products) {
      await adminPage.goto(`/admin/catalog/products/edit/${id}`);
      await expect(adminPage.locator('#name')).toHaveValue(name);
      await expect(adminPage.locator('#url_key')).toHaveValue(sku);
    }
  } finally {
    for (const { sku } of products) {
      await deleteProductBySku(adminPage, sku);
    }
  }
});
