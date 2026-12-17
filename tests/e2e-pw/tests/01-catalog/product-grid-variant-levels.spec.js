const { test, expect } = require('../../utils/fixtures');
const { navigateTo, generateUid, searchInDataGrid, openFilterDrawer, waitForAppReady } = require('../../utils/helpers');
const { createConfigurableProduct, deleteProductBySku } = require('../../utils/product-helpers');

const AXIS_VALUE = 'Red';

function gridRow(adminPage, sku) {
  return adminPage.locator('div.row.grid').filter({
    has: adminPage.locator('p.truncate:not(.text-xs)', { hasText: new RegExp(`^${sku}$`) }),
  });
}

async function createModelWithVariant(adminPage, parentSku) {
  const parentId = await createConfigurableProduct(adminPage, parentSku);

  await adminPage.goto(`/admin/catalog/products/edit/${parentId}`);
  await waitForAppReady(adminPage);

  await adminPage.getByRole('button', { name: /Select Color/i }).click();
  await adminPage.getByRole('button', { name: 'Add New', exact: true }).click();

  const addModal = adminPage.locator('.fixed').filter({ hasText: /Add a new Color/i }).first();
  await addModal.waitFor({ state: 'visible', timeout: 10000 });

  await addModal.locator('.multiselect__tags').first().click();
  await addModal.locator('.multiselect__content-wrapper').first().waitFor({ state: 'visible', timeout: 5000 });
  await addModal.locator('.multiselect__option', { hasText: AXIS_VALUE }).first().click();

  const createButton = addModal.getByRole('button', { name: 'Create', exact: true });
  await expect(createButton).toBeEnabled({ timeout: 5000 });
  await createButton.click();

  await adminPage.waitForURL(
    (url) => {
      const match = url.pathname.match(/\/admin\/catalog\/products\/edit\/(\d+)/);

      return !! match && Number(match[1]) !== parentId;
    },
    { waitUntil: 'domcontentloaded', timeout: 30000 }
  );

  return adminPage.locator('input[name="sku"]').inputValue();
}

test.describe('Product grid variant levels', () => {
  test('shows the parent chain, the variant count and the level views', async ({ adminPage }) => {
    test.setTimeout(180000);

    const parentSku = `lvl-cfg-${generateUid()}`;
    const childSku = await createModelWithVariant(adminPage, parentSku);

    await test.step('the variant shows its parent under the SKU and the model counts it', async () => {
      await adminPage.evaluate(() => localStorage.removeItem('datagrids'));
      await navigateTo(adminPage, 'products');
      await expect(adminPage.getByText('Variants', { exact: true })).toHaveCount(0);
      await adminPage.route(/\/admin\/catalog\/products\?/, async route => {
        if (route.request().resourceType() !== 'xhr') {
          return route.continue();
        }

        const url = new URL(route.request().url());
        if (!url.searchParams.has('managedColumns[]')) {
          for (const column of ['sku', 'type', 'variant_count']) {
            url.searchParams.append('managedColumns[]', column);
          }
        }

        await route.continue({ url: url.toString() });
      });
      await searchInDataGrid(adminPage, parentSku);

      await expect(adminPage.getByText('Variants', { exact: true }).first()).toBeVisible();

      const childRow = gridRow(adminPage, childSku);
      await expect(childRow.locator('p.text-xs', { hasText: new RegExp(`^${parentSku}$`) })).toBeVisible();

      const parentRow = gridRow(adminPage, parentSku);
      await expect(parentRow.locator('p.text-xs')).toHaveCount(0);
      await expect(parentRow.getByRole('link', { name: '1 variant', exact: true })).toBeVisible();
    });

    await test.step('the count opens the grid filtered to that model\'s children', async () => {
      await gridRow(adminPage, parentSku).getByRole('link', { name: '1 variant', exact: true }).click();
      await adminPage.waitForURL(/filters%5Bparent%5D%5B%5D=|filters\[parent\]\[\]=/, { timeout: 30000 });
      await waitForAppReady(adminPage);

      await expect(gridRow(adminPage, childSku)).toBeVisible();
      await expect(gridRow(adminPage, parentSku)).toHaveCount(0);
    });

    await test.step('the top level view hides the variant and keeps the model', async () => {
      await adminPage.evaluate(() => localStorage.removeItem('datagrids'));
      await navigateTo(adminPage, 'products');
      await searchInDataGrid(adminPage, parentSku);

      await adminPage.locator('[data-toolbar-filter="listing_view"]').click();
      await adminPage.locator('[data-toolbar-filter-option="top_level"]').click();
      await waitForAppReady(adminPage);

      await expect(adminPage.locator('[data-toolbar-filter="listing_view"]')).toContainText('Grouped');
      await expect(gridRow(adminPage, parentSku)).toBeVisible();
      await expect(gridRow(adminPage, childSku)).toHaveCount(0);
    });

    await test.step('the sellable view hides the model and keeps the variant', async () => {
      await adminPage.locator('[data-toolbar-filter="listing_view"]').click();
      await adminPage.locator('[data-toolbar-filter-option="sellable"]').click();
      await waitForAppReady(adminPage);

      await expect(gridRow(adminPage, childSku)).toBeVisible();
      await expect(gridRow(adminPage, parentSku)).toHaveCount(0);
    });

    await test.step('the view stays out of the filter drawer', async () => {
      await openFilterDrawer(adminPage);

      await expect(adminPage.locator('[data-datagrid-filter="listing_view"]')).toHaveCount(0);
    });

    await navigateTo(adminPage, 'products');
    await adminPage.evaluate(() => localStorage.removeItem('datagrids'));
    await deleteProductBySku(adminPage, parentSku);
  });
});
