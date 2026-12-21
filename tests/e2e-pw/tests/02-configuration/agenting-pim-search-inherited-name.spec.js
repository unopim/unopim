const { test, expect } = require('../../utils/fixtures');
const { gotoPage, clickSave } = require('../../utils/helpers');
const { skipUnlessLoopback, sendJson, withMockPlatform } = require('../../utils/mock-llm');
const { fillRequiredProductFields } = require('../../utils/gallery-helpers');
const { deleteProductBySku } = require('../../utils/product-helpers');

const STRUCTURE_CODE = 'e2e_color_size';
const STRUCTURES_URL = '/admin/catalog/attribute-families/edit/1/variant-structures';

/** Add a color → size structure to the default family and return its id. */
async function ensureVariantStructure(page, sku) {
  await page.goto('/admin/catalog/products', { waitUntil: 'load' });

  await sendJson(page, 'put', STRUCTURES_URL, {
    structure: { code: STRUCTURE_CODE, name: 'E2E Color Size', levels: 2, axes: { level_1: ['color'], level_2: ['size'] }, placements: {} },
  });

  const offered = await sendJson(page, 'post', '/admin/catalog/products/create', { type: 'configurable', attribute_family_id: 1, sku });
  const structureId = ((await offered.json()).data?.variant_structures ?? []).find((s) => s.code === STRUCTURE_CODE)?.id;

  expect(structureId, 'two-level variant structure is offered').toBeTruthy();

  return structureId;
}

/**
 * Create a configurable product on the given variant structure,
 * name it, then add one variant group and one child under it.
 */
async function createTwoLevelProduct(page, sku, name, structureId) {
  const created = await sendJson(page, 'post', '/admin/catalog/products/create', { type: 'configurable', attribute_family_id: 1, sku, variant_structure_id: structureId });
  const createdBody = await created.json();
  const parentId = String(createdBody.data?.redirect_url ?? createdBody.redirect_url ?? '').match(/products\/edit\/(\d+)/)?.[1];

  expect(parentId, JSON.stringify(createdBody)).toBeTruthy();

  await gotoPage(page, `/admin/catalog/products/edit/${parentId}`);
  await fillRequiredProductFields(page, name);
  await clickSave(page, 'Save Product');
  await expect(page.locator('#app').getByText(/Product updated successfully/i)).toBeVisible({ timeout: 20000 });

  const group = await sendJson(page, 'post', `/admin/catalog/products/${parentId}/variant-node`, { role: 'variant_group', sku: `${sku}-RED`, values: { color: 'Red' } });
  expect(group.ok(), await group.text()).toBeTruthy();

  const groupId = (await group.json()).data.id;
  const child = await sendJson(page, 'post', `/admin/catalog/products/${parentId}/variant-node`, { role: 'simple', parent_id: groupId, sku: `${sku}-RED-S`, values: { size: 'S' } });
  expect(child.ok(), await child.text()).toBeTruthy();
}

/** Remove the structure the spec added, so later specs see the default family unchanged. */
async function deleteVariantStructure(page, id) {
  const deleted = await sendJson(page, 'delete', `${STRUCTURES_URL}/${id}`);

  expect(deleted.ok(), await deleted.text()).toBeTruthy();
}

/**
 * Search Products must show a variant group and its child products under the Name they
 * inherit from the configurable parent, not "(unnamed)" or their own url_key/SKU.
 * A mock LLM calls search_products and echoes each sku=name pair.
 */
test.describe('Agenting PIM - Search Products inherited names', { tag: '@global-state' }, () => {
  test('shows the parent name for variant groups and child products', async ({ adminPageWithWidget: page }) => {
    test.setTimeout(180000);
    skipUnlessLoopback(test);

    const stamp = Date.now();
    const sku = `E2E-INHERIT-${stamp}`;
    const name = `Inherited Tee ${stamp}`;
    const script = {
      capability: 'Search Products',
      tool: 'search_products',
      args: { query: sku },
      describe: (result) => `FOUND: ${(result.products ?? []).map((product) => `${product.sku}=${product.name}`).join('; ')}`,
    };
    let structureId = null;

    try {
      structureId = await ensureVariantStructure(page, sku);
      await createTwoLevelProduct(page, sku, name, structureId);

      await withMockPlatform(page, script, async (panel) => {
        await panel.locator('textarea').first().fill(`Search products ${sku}`);
        await page.getByRole('button', { name: 'Send' }).click();

        await expect(panel).toContainText('FOUND:', { timeout: 60000 });
        await expect(panel).toContainText(`${sku}-RED=${name}`);
        await expect(panel).toContainText(`${sku}-RED-S=${name}`);
        await expect(panel).not.toContainText('(unnamed)');
      });
    } finally {
      await deleteProductBySku(page, `${sku}-RED-S`);
      await deleteProductBySku(page, `${sku}-RED`);
      await deleteProductBySku(page, sku);

      if (structureId) {
        await deleteVariantStructure(page, structureId);
      }
    }
  });
});
