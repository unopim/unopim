const { test, expect } = require('../../utils/fixtures');
const { generateUid } = require('../../utils/helpers');
const { SMART_IMPORT_LIST, uploadSmartImport, waitForSmartImportText, waitForSmartImportCompletion } = require('../../utils/smart-import-helpers');

/**
 * A product file with the columns the demo catalog requires and a price for each of its currencies.
 * The batch column is named per run, so no mapping saved by an earlier run matches it.
 */
function productFile(uid, batch = 'a') {
  const header = `SKU,Name,Short Description,Description,Price (USD),Price (EUR),Pack Size,Batch ${uid}`;
  const rows = [
    `SI-${uid}-${batch}1,Linen Shirt ${uid},Light shirt,A light linen shirt,19.90,18.50,1,${batch}`,
    `SI-${uid}-${batch}2,Cotton Shirt ${uid},Soft shirt,A soft cotton shirt,24.50,22.90,5,${batch}`,
  ];

  return { name: `smart-import-${uid}-${batch}.csv`, mimeType: 'text/csv', buffer: Buffer.from([header, ...rows].join('\n') + '\n') };
}

test.describe('Smart Import', () => {
  test('imports a product file from upload to catalog, then reuses its mapping', async ({ adminPage }) => {
    const uid = generateUid();

    const timeOrigin = await uploadSmartImport(adminPage, productFile(uid));
    await waitForSmartImportText(adminPage, 'Match your columns');
    expect(await adminPage.evaluate(() => performance.timeOrigin)).toBe(timeOrigin);

    await expect(adminPage.getByText('Pack Size').first()).toBeVisible();
    await adminPage.getByRole('button', { name: 'Check products', exact: true }).click();

    await waitForSmartImportText(adminPage, 'Import 2 products');
    expect(await adminPage.evaluate(() => performance.timeOrigin)).toBe(timeOrigin);
    await adminPage.getByRole('button', { name: 'Import 2 products' }).click();
    await adminPage.getByRole('button', { name: 'Agree', exact: true }).click();

    await waitForSmartImportCompletion(adminPage);
    expect(await adminPage.evaluate(() => performance.timeOrigin)).toBe(timeOrigin);

    await adminPage.goto('/admin/catalog/products');
    await adminPage.getByRole('textbox', { name: 'Search', exact: true }).fill(`SI-${uid}`);
    await adminPage.keyboard.press('Enter');
    await expect(adminPage.getByText(`SI-${uid}-a1`)).toBeVisible({ timeout: 20000 });
    await expect(adminPage.getByText(`SI-${uid}-a2`)).toBeVisible();

    await uploadSmartImport(adminPage, productFile(uid, 'b'));
    await waitForSmartImportText(adminPage, 'Import 2 products');
    await expect(adminPage.getByText('Ready to import').first()).toBeVisible();
  });

  test('keeps + All and Reset available together on the columns screen', async ({ adminPage }) => {
    const uid = generateUid();

    await uploadSmartImport(adminPage, productFile(uid));
    await waitForSmartImportText(adminPage, 'Match your columns');

    const all = adminPage.getByRole('button', { name: 'New attribute for every empty column' });

    await expect(all).toBeVisible();
    await all.click();

    await expect(adminPage.getByText('New attributes on save', { exact: false })).toBeVisible();
    const undo = adminPage.getByRole('button', { name: 'Undo new attributes' });

    await expect(undo).toBeVisible();
    await undo.click();
    await expect(all).toBeVisible();
    await expect(undo).toBeHidden();
  });

  test('creates attributes for the columns holding one value from their own + All', async ({ adminPage }) => {
    const uid = generateUid();

    await uploadSmartImport(adminPage, productFile(uid));
    await waitForSmartImportText(adminPage, 'Match your columns');

    await adminPage.getByRole('button', { name: 'New attribute for every empty column' }).click();

    await expect(adminPage.getByText(`New attribute: Batch ${uid}`, { exact: false })).toBeHidden();

    await adminPage.getByRole('button', { name: 'New attribute for each of these columns' }).click();

    await expect(adminPage.getByText(`New attribute: Batch ${uid}`, { exact: false })).toBeVisible();
    await expect(adminPage.getByText('New attributes on save: 2')).toBeVisible();
  });

  test('focuses the affected column when following a mapping problem', async ({ adminPage }) => {
    const uid = generateUid();
    const csv = `sku,name,children,Batch ${uid}\nSI-${uid},Shirt,missing-${uid},test\n`;
    const timeOrigin = await uploadSmartImport(adminPage, {
      name: `children-${uid}.csv`, mimeType: 'text/csv', buffer: Buffer.from(csv),
    });
    await waitForSmartImportText(adminPage, 'Match your columns');
    await adminPage.getByRole('button', { name: 'Check products', exact: true }).click();
    await adminPage.getByRole('link', { name: 'Change the column mapping' }).click({ timeout: 45000 });

    const row = adminPage.locator('#smart-import-form [data-focus="children"]');
    await expect(row.locator('input.multiselect__input')).toBeFocused();
    await expect(row).toBeInViewport();
    expect(await adminPage.evaluate(() => performance.timeOrigin)).toBe(timeOrigin);
  });

  test('creates the missing categories a file names from the problems tab, then gets its rows ready', async ({ adminPage }) => {
    const uid = generateUid();
    const path = `Zq${uid} Garden > Zq${uid} Tools`;
    const header = `SKU,Name,Short Description,Description,Price (USD),Price (EUR),Categories,Batch ${uid}`;
    const rows = [
      `SI-${uid}-c1,Rake ${uid},Rake,A garden rake,9.90,9.10,${path},c`,
      `SI-${uid}-c2,Hoe ${uid},Hoe,A garden hoe,12.50,11.40,${path},c`,
    ];

    await uploadSmartImport(adminPage, { name: `smart-import-${uid}-c.csv`, mimeType: 'text/csv', buffer: Buffer.from([header, ...rows].join('\n') + '\n') });
    await waitForSmartImportText(adminPage, 'Match your columns');
    await adminPage.getByRole('button', { name: 'Check products', exact: true }).click();

    await waitForSmartImportText(adminPage, `The category does not exist: ${path}`);

    await adminPage.locator('input[type="checkbox"][name="create_categories"]').locator('xpath=..').click();
    await adminPage.getByRole('button', { name: 'Save changes' }).click();

    await waitForSmartImportText(adminPage, 'Import 2 products');
    await expect(adminPage.getByText(`The category does not exist: ${path}`)).toHaveCount(0);
  });

  test('deletes a run from the list', async ({ adminPage }) => {
    const uid = generateUid();
    const file = productFile(uid, 'd');

    await uploadSmartImport(adminPage, file);
    await waitForSmartImportText(adminPage, 'Match your columns');

    await adminPage.goto(SMART_IMPORT_LIST);

    const row = adminPage.locator('div.row.grid').filter({ hasText: file.name }).first();

    await expect(row).toBeVisible({ timeout: 20000 });
    await row.locator('span.icon-delete').click();
    await adminPage.getByRole('button', { name: 'Delete', exact: true }).click();

    await expect(adminPage.locator('div.row.grid').filter({ hasText: file.name })).toHaveCount(0, { timeout: 20000 });
  });

  test('refuses a file that is not a spreadsheet', async ({ adminPage }) => {
    await adminPage.goto(SMART_IMPORT_LIST);
    await adminPage.getByRole('button', { name: 'Upload file' }).click();
    await adminPage.locator('input[type="file"]').setInputFiles({ name: 'shell.php', mimeType: 'text/plain', buffer: Buffer.from('<?php echo 1;') });
    await adminPage.getByRole('button', { name: 'Upload', exact: true }).click();

    await expect(adminPage).toHaveURL(new RegExp(`${SMART_IMPORT_LIST}$`));
    await expect(adminPage.locator('.text-red-600, [role="alert"]').first()).toBeVisible();
  });
});

test('selects a mapped column locale and restores its fallback with the keyboard', async ({ adminPage }) => {
  await uploadSmartImport(adminPage, productFile(generateUid()));
  await waitForSmartImportText(adminPage, 'Match your columns');
  const field = adminPage.locator('input[type="hidden"][name^="scopes["][name$="[locale]"]').first();
  const picker = field.locator('xpath=following-sibling::*[1]');
  const toggle = picker.getByTestId('dropdown-toggle').getByRole('button');
  const panel = picker.getByTestId('dropdown-panel');

  await toggle.focus();
  await adminPage.keyboard.press('Enter');
  await adminPage.keyboard.press('Tab');
  await adminPage.keyboard.press('Tab');
  await expect(panel.getByRole('button').nth(1)).toBeFocused();
  await adminPage.keyboard.press('Enter');
  await expect(field).not.toHaveValue('');
  await expect(toggle).toBeFocused();
  await adminPage.keyboard.press('Enter');
  await adminPage.keyboard.press('Tab');
  await adminPage.keyboard.press('Space');
  await expect(field).toHaveValue('');
  await expect(toggle).toBeFocused();
});
