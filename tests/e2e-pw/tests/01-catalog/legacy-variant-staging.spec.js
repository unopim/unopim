const path = require('path');
const { execFileSync } = require('child_process');
const { test, expect } = require('../../utils/fixtures');
const { generateUid } = require('../../utils/helpers');
const { deleteProductBySku } = require('../../utils/product-helpers');

/** Create a legacy parent, which the current product creation screen no longer offers. */
function legacyParent(sku) {
  const script = String.raw`
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    echo app(Webkul\Product\Repositories\ProductRepository::class)->create([
        'sku' => $argv[1], 'type' => 'configurable', 'attribute_family_id' => 1,
        'super_attributes' => ['color'],
    ])->id;
  `;
  return execFileSync('php', ['-r', script, sku], { cwd: path.resolve(__dirname, '../../../..'), encoding: 'utf8' }).trim();
}

test('keeps staged variant edits, additions and removals across pages and search', async ({ adminPage }) => {
  const sku = `legacy-${generateUid()}`;
  const id = legacyParent(sku);
  const rows = Array.from({ length: 12 }, (_, i) => ({
    id: i + 1, sku: `${sku}-${i + 1}`, values: { common: { color: 'red' } },
  }));

  await adminPage.route(`**/catalog/products/${id}/variants`, async route => {
    const { page, query, exclude } = route.request().postDataJSON();
    const matches = rows.filter(row => !exclude.includes(row.id) && (!query || row.sku.includes(query)));
    const from = (page - 1) * 10;
    await route.fulfill({ json: {
      data: matches.slice(from, from + 10),
      meta: { current_page: page, last_page: Math.ceil(matches.length / 10), total: matches.length, from: from + 1, to: Math.min(from + 10, matches.length) },
    } });
  });
  await adminPage.route('**/catalog/products/check-variant', route => route.fulfill({ json: {} }));

  try {
    await adminPage.goto(`/admin/catalog/products/edit/${id}`);
    const panel = adminPage.locator('div.relative').filter({ has: adminPage.locator('input[name="variants_partial"]') }).last();
    const row = number => panel.getByText(`SKU - ${sku}-${number}`, { exact: true }).locator('xpath=../../..');
    await expect(row(1)).toBeVisible();
    await panel.getByRole('button', { name: 'Add Variant', exact: true }).click();
    const modal = adminPage.getByRole('dialog').filter({ hasText: 'Add Variant' });
    await modal.locator('input[name="sku"]').fill(`${sku}-added`);
    await modal.locator('.multiselect__tags').click();
    await modal.locator('.multiselect__option').filter({ hasText: /Blue/i }).first().click();
    await modal.getByRole('button', { name: 'Add', exact: true }).click();
    await expect(panel.locator('input[name="variants[variant_0][sku]"]')).toHaveValue(`${sku}-added`);

    await row(1).getByRole('button', { name: 'Edit', exact: true }).click();
    const editor = adminPage.locator('[data-drawer-panel]').filter({ has: adminPage.locator('input[name="sku"]') });
    await expect(editor.locator('input[name="sku"]')).toHaveValue(`${sku}-1`);
    await editor.locator('input[name="sku"]').fill(`${sku}-edited`);
    await editor.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(panel.locator('input[name="variants[1][sku]"]')).toHaveValue(`${sku}-edited`);
    await row(2).getByRole('button', { name: 'Delete', exact: true }).click();
    await adminPage.getByRole('alertdialog').getByRole('button', { name: 'Delete', exact: true }).click();
    await expect(row(2)).toHaveCount(0);
    await panel.getByRole('button', { name: 'Next Page' }).click();
    await expect(row(12)).toBeVisible();
    await panel.locator('input[name="variant_sku_search"]').fill(`${sku}-3`);
    await expect(row(3)).toBeVisible();

    await expect(panel.locator('input[name="variants[variant_0][sku]"]')).toHaveValue(`${sku}-added`);
    await expect(panel.locator('input[name="variants[1][sku]"]')).toHaveValue(`${sku}-edited`);
    await expect(panel.locator('input[name="removed_variants[]"]')).toHaveValue('2');
  } finally {
    await deleteProductBySku(adminPage, sku);
  }
});
