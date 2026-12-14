const { expect } = require('./fixtures');

const SMART_IMPORT_LIST = '/admin/data-transfer/smart-imports';

/**
 * Upload a file on the Smart Import list and wait for its run page.
 */
async function uploadSmartImport(page, file) {
  await page.goto(SMART_IMPORT_LIST);
  await page.getByRole('button', { name: 'Upload file' }).click();
  await page.locator('input[type="file"]').setInputFiles(file);
  await page.getByRole('button', { name: 'Upload', exact: true }).click();
  await page.waitForURL(/\/admin\/data-transfer\/smart-imports\/\d+/, { timeout: 30000 });
}

/**
 * Reload the run page until the text shows; runs are read and checked by the queue.
 */
async function waitForSmartImportText(page, text, timeout = 90000) {
  await expect(async () => {
    await page.reload();
    await expect(page.getByText(text, { exact: false }).first()).toBeVisible({ timeout: 2000 });
  }).toPass({ timeout, intervals: [1000, 2000, 3000] });
}

module.exports = {
  SMART_IMPORT_LIST,
  uploadSmartImport,
  waitForSmartImportText,
};
