const fs = require('fs');
const { test, expect } = require('../../utils/fixtures');
const { skipUnlessLoopback, withMockPlatform } = require('../../utils/mock-llm');
const { createSimpleProductRecord, deleteProductBySku } = require('../../utils/product-helpers');

const JSON_HEADERS = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

/** Echo the tool result so the test can read it from the chat. */
const describe = (result) => `DONE: ${JSON.stringify(result.result)}`;

test.describe('Agenting PIM - Export and Import Products capabilities', { tag: '@global-state' }, () => {
  test('exports products to a csv downloadable from the chat and the job tracker', async ({ adminPageWithWidget: page }) => {
    test.setTimeout(120000);
    skipUnlessLoopback(test);

    const sku = `E2E-AGENT-EXPORT-${Date.now()}`;

    try {
      await createSimpleProductRecord(page, sku);

      await withMockPlatform(page, { capability: 'Export Products', tool: 'export_products', args: { skus: sku, format: 'csv' }, describe }, async (panel) => {
        await panel.locator('textarea').first().fill(`Export product ${sku} to CSV`);
        await page.getByRole('button', { name: 'Send' }).click();

        await expect(panel).toContainText('DONE:', { timeout: 60000 });

        const downloadPromise = page.waitForEvent('download');
        await panel.getByRole('button', { name: 'Download' }).last().click();
        const download = await downloadPromise;

        expect(download.suggestedFilename()).toBe('products-export.csv');
        expect(fs.readFileSync(await download.path(), 'utf8')).toContain(sku);

        const trackerId = (await panel.textContent()).match(/"tracker_id":(\d+)/)?.[1];
        const tracked = await page.request.get(`/admin/data-transfer/job-tracker/track/download/${trackerId}`);

        expect(tracked.status()).toBe(200);
        expect(await tracked.text()).toContain(sku);
      });
    } finally {
      await deleteProductBySku(page, sku);
    }
  });

  test('imports a product csv in the core export format into the catalog', async ({ adminPageWithWidget: page }, testInfo) => {
    test.setTimeout(120000);
    skipUnlessLoopback(test);

    const sku = `E2E-AGENT-IMPORT-${Date.now()}`;
    const csvPath = testInfo.outputPath('agentic-import.csv');

    fs.writeFileSync(csvPath, [
      'sku;type;status;name;description;short_description;price (USD);price (EUR)',
      `${sku};simple;true;Agentic Import ${sku};Imported description;Imported summary;12.5;11`,
    ].join('\n'));

    try {
      await withMockPlatform(page, { capability: 'Bulk Import CSV', tool: 'import_products', args: {}, describe }, async (panel) => {
        await panel.locator('input[type="file"]').setInputFiles(csvPath);
        await panel.locator('textarea').first().fill('Import the products from this CSV');
        await page.getByRole('button', { name: 'Send' }).click();

        await expect(panel).toContainText('DONE:', { timeout: 60000 });
        await expect(panel).not.toContainText('ERROR:');
      });

      let product = null;

      await expect.poll(async () => {
        const grid = await page.request.get('/admin/catalog/products', { headers: JSON_HEADERS, params: { 'filters[sku][]': sku } });
        product = ((await grid.json()).records ?? []).find((row) => row.sku === sku) ?? null;

        return product;
      }, { message: `${sku} was not imported`, timeout: 60000 }).toBeTruthy();

      await page.goto(`/admin/catalog/products/edit/${product.product_id}`);

      await expect(page.locator('input[name$="[price][USD]"]').first()).toHaveValue(/^12\.50?$/);
    } finally {
      await deleteProductBySku(page, sku);
    }
  });
});
