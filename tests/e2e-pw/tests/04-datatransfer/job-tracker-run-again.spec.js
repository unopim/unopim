const path = require('path');
const { test, expect } = require('../../utils/fixtures');
const { navigateTo, generateUid, clickSaveAndExpect } = require('../../utils/helpers');

const CATEGORY_FIXTURE = path.join(__dirname, '../../assets/categories-with-product-counts.csv');

/**
 * Create a CSV export job and land on its export page.
 */
async function createExport(adminPage, code) {
  await navigateTo(adminPage, 'exports');
  await adminPage.getByRole('link', { name: 'Create Export' }).click();
  await adminPage.getByRole('textbox', { name: 'Code' }).fill(code);
  await adminPage.locator('input[name="filters[file_format]"]').locator('..').locator('.multiselect__placeholder, .multiselect__single').click();
  await adminPage.getByRole('option', { name: 'CSV' }).locator('span').first().click();
  await clickSaveAndExpect(adminPage, 'Save changes', /Export created successfully/i);
  await expect(adminPage).toHaveURL(/\/admin\/data-transfer\/exports\/export\/\d+/);
}

/**
 * Create a category import job from the CSV fixture and land on its import page.
 */
async function createImport(adminPage, code) {
  await navigateTo(adminPage, 'imports');
  await adminPage.getByRole('link', { name: 'Create Import' }).click();
  await adminPage.getByRole('textbox', { name: 'Code' }).fill(code);
  await adminPage.getByRole('textbox', { name: 'Field Separator' }).fill(',');
  await adminPage.locator('input[type="file"][name="file"]').setInputFiles(CATEGORY_FIXTURE);
  await clickSaveAndExpect(adminPage, 'Save changes', /Import created successfully/i);
  await expect(adminPage).toHaveURL(/\/admin\/data-transfer\/imports\/import\/\d+/);
}

/**
 * Delete the import or export job with the given code, if it still exists.
 */
async function deleteJob(adminPage, listing, code) {
  await navigateTo(adminPage, listing);
  await adminPage.getByRole('textbox', { name: 'Search' }).fill(code);
  await adminPage.keyboard.press('Enter');
  await adminPage.waitForLoadState('networkidle');

  const deleteButton = adminPage.locator('span[title="Delete"]').first();

  if (await deleteButton.isVisible({ timeout: 5000 }).catch(() => false)) {
    await deleteButton.click();
    await adminPage.getByRole('button', { name: 'Delete' }).click();
    await expect(adminPage.locator('#app').getByText(/(Import|Export) deleted successfully/i)).toBeVisible({ timeout: 20000 });
  }
}

/**
 * Run the job from its page, wait for the tracker to complete, and follow Run Again back to the same job page.
 */
async function expectRunAgainReopensJob(adminPage, runButton) {
  const jobUrl = adminPage.url();

  await adminPage.getByRole('button', { name: runButton }).click();
  await expect(adminPage).toHaveURL(/\/admin\/data-transfer\/job-tracker\/track\/\d+/);

  const runAgain = adminPage.getByRole('link', { name: 'Run Again' });

  await expect(runAgain).toBeVisible({ timeout: 90000 });
  await expect(runAgain.locator('.icon-refresh')).toBeVisible();
  await expect(runAgain).toHaveAttribute('href', jobUrl);

  await runAgain.click();

  await expect(adminPage).toHaveURL(jobUrl);
  await expect(adminPage.getByRole('button', { name: runButton })).toBeVisible();
}

test.describe('Job tracker Run Again', () => {
  test.setTimeout(180000);

  test('a completed export offers Run Again, which reopens the same export', async ({ adminPage }) => {
    const code = `run-again-exp-${generateUid()}`;

    await createExport(adminPage, code);

    try {
      await expectRunAgainReopensJob(adminPage, 'Export Now');
    } finally {
      await deleteJob(adminPage, 'exports', code);
    }
  });

  test('a completed import offers Run Again, which reopens the same import', async ({ adminPage }) => {
    const code = `run-again-imp-${generateUid()}`;

    await createImport(adminPage, code);

    try {
      await expectRunAgainReopensJob(adminPage, 'Import Now');
    } finally {
      await deleteJob(adminPage, 'imports', code);
    }
  });
});
