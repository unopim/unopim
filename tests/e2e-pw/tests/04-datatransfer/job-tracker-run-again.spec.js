const path = require('path');
const { test, expect } = require('../../utils/fixtures');
const {
  navigateTo,
  generateUid,
  clickSaveAndExpect,
  createCsvExportJob,
  deleteDataTransferJob,
} = require('../../utils/helpers');

const CATEGORY_FIXTURE = path.join(__dirname, '../../assets/categories-with-product-counts.csv');

/**
 * Create a category import job from the CSV fixture and land on its import page.
 */
async function createCategoryImport(adminPage, code) {
  await navigateTo(adminPage, 'imports');
  await adminPage.getByRole('link', { name: 'Create Import' }).click();
  await adminPage.getByRole('textbox', { name: 'Code' }).fill(code);
  await adminPage.getByRole('textbox', { name: 'Field Separator' }).fill(',');
  await adminPage.locator('input[type="file"][name="file"]').setInputFiles(CATEGORY_FIXTURE);
  await clickSaveAndExpect(adminPage, 'Save changes', /Import created successfully/i);
  await expect(adminPage).toHaveURL(/\/admin\/data-transfer\/imports\/import\/\d+/, { timeout: 30000 });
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

    await createCsvExportJob(adminPage, code);

    try {
      await expectRunAgainReopensJob(adminPage, 'Export Now');
    } finally {
      await deleteDataTransferJob(adminPage, 'exports', code);
    }
  });

  test('a completed import offers Run Again, which reopens the same import', async ({ adminPage }) => {
    const code = `run-again-imp-${generateUid()}`;

    await createCategoryImport(adminPage, code);

    try {
      await expectRunAgainReopensJob(adminPage, 'Import Now');
    } finally {
      await deleteDataTransferJob(adminPage, 'imports', code);
    }
  });
});
