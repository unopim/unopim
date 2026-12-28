const { expect } = require('./fixtures');

const SMART_IMPORT_LIST = '/admin/data-transfer/smart-imports';

/**
 * Upload a file on the Smart Import list and wait for its run page.
 */
async function uploadSmartImport(page, file) {
  await page.goto(SMART_IMPORT_LIST);
  const timeOrigin = await page.evaluate(() => performance.timeOrigin);
  await page.getByRole('button', { name: 'Upload file' }).click();
  await page.locator('input[type="file"]').setInputFiles(file);
  await page.getByRole('button', { name: 'Upload', exact: true }).click();
  await page.waitForURL(/\/admin\/data-transfer\/smart-imports\/\d+/, { timeout: 30000 });

  return timeOrigin;
}

async function waitForSmartImportText(page, text, timeout = 90000) {
  await expect(page.getByRole('main').getByText(text, { exact: false }).first()).toBeVisible({ timeout });
}

async function waitForSmartImportCompletion(page) {
  const header = page.getByRole('main').getByRole('heading', { level: 1 });
  await expect(header.getByText('Completed', { exact: true })).toBeVisible({ timeout: 180000 });
}

module.exports = {
  SMART_IMPORT_LIST,
  uploadSmartImport,
  waitForSmartImportText,
  waitForSmartImportCompletion,
};
