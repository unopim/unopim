const { test, expect } = require('../../utils/fixtures');
const { generateUid } = require('../../utils/helpers');

const LIST = '/admin/data-transfer/smart-imports';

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

async function upload(page, file) {
  await page.goto(LIST);
  await page.getByRole('button', { name: 'Upload file' }).click();
  await page.locator('input[type="file"]').setInputFiles(file);
  await page.getByRole('button', { name: 'Upload', exact: true }).click();
  await page.waitForURL(/\/admin\/data-transfer\/smart-imports\/\d+/, { timeout: 30000 });
}

async function waitForText(page, text, timeout = 90000) {
  await expect(async () => {
    await page.reload();
    await expect(page.getByText(text, { exact: false }).first()).toBeVisible({ timeout: 2000 });
  }).toPass({ timeout, intervals: [1000, 2000, 3000] });
}

test.describe('Smart Import', () => {
  test('imports a product file from upload to catalog, then reuses its mapping', async ({ adminPage }) => {
    const uid = generateUid();

    await upload(adminPage, productFile(uid));
    await waitForText(adminPage, 'Match your columns');

    await expect(adminPage.getByText('Pack Size').first()).toBeVisible();
    await adminPage.getByRole('button', { name: 'Check products', exact: true }).click();

    await waitForText(adminPage, 'Import 2 products');
    await adminPage.getByRole('button', { name: 'Import 2 products' }).click();
    await adminPage.getByRole('button', { name: 'Agree', exact: true }).click();

    await waitForText(adminPage, 'Completed', 180000);

    await adminPage.goto('/admin/catalog/products');
    await adminPage.getByRole('textbox', { name: 'Search', exact: true }).fill(`SI-${uid}`);
    await adminPage.keyboard.press('Enter');
    await expect(adminPage.getByText(`SI-${uid}-a1`)).toBeVisible({ timeout: 20000 });
    await expect(adminPage.getByText(`SI-${uid}-a2`)).toBeVisible();

    await upload(adminPage, productFile(uid, 'b'));
    await waitForText(adminPage, 'Import 2 products');
    await expect(adminPage.getByText('Ready to import').first()).toBeVisible();
  });

  test('keeps + All and Reset available together on the columns screen', async ({ adminPage }) => {
    const uid = generateUid();

    await upload(adminPage, productFile(uid));
    await waitForText(adminPage, 'Match your columns');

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

    await upload(adminPage, productFile(uid));
    await waitForText(adminPage, 'Match your columns');

    await adminPage.getByRole('button', { name: 'New attribute for every empty column' }).click();

    await expect(adminPage.getByText(`New attribute: Batch ${uid}`, { exact: false })).toBeHidden();

    await adminPage.getByRole('button', { name: 'New attribute for each of these columns' }).click();

    await expect(adminPage.getByText(`New attribute: Batch ${uid}`, { exact: false })).toBeVisible();
    await expect(adminPage.getByText('New attributes on save: 2')).toBeVisible();
  });

  test('refuses a file that is not a spreadsheet', async ({ adminPage }) => {
    await adminPage.goto(LIST);
    await adminPage.getByRole('button', { name: 'Upload file' }).click();
    await adminPage.locator('input[type="file"]').setInputFiles({ name: 'shell.php', mimeType: 'text/plain', buffer: Buffer.from('<?php echo 1;') });
    await adminPage.getByRole('button', { name: 'Upload', exact: true }).click();

    await expect(adminPage).toHaveURL(new RegExp(`${LIST}$`));
    await expect(adminPage.locator('.text-red-600, [role="alert"]').first()).toBeVisible();
  });
});
