const { test, expect } = require('../../../../utils/fixtures');
const { navigateTo, clickSaveAndExpect, waitForAppReady } = require('../../../../utils/helpers');
const path = require('path');

test.describe('Locale Import', () => {
    // Fixed code (not a per-module uid): the runner can re-evaluate the module per
    // test, so a uid would differ between Create and Run/Delete and the later tests
    // would search a code that was never created. CI runs on a fresh DB, so a stable
    // code cannot collide on the unique constraint.
    const importCode = 'locale-import-e2e';

    test('Create Locale Import', async ({ adminPage }) => {
        await navigateTo(adminPage, 'imports');
        await adminPage.getByRole('link', { name: 'Create Import' }).click();

        await adminPage.getByRole('textbox', { name: 'Code' }).fill(importCode);

        await adminPage.locator('#import-type').locator('.multiselect__single, .multiselect__placeholder').first().click();
        await adminPage.getByRole('option', { name: 'Locales' }).locator('span').first().click();

        const fileInput = adminPage.locator('input[type="file"][name="file"]');
        const assetPath = path.join(__dirname, '../../../../assets/locales.csv');
        await fileInput.setInputFiles(assetPath);

        await clickSaveAndExpect(adminPage, 'Save changes', /Import created successfully/i);
    });

    test('Run Locale Import', async ({ adminPage }) => {
        await navigateTo(adminPage, 'imports');
        await adminPage.getByRole('textbox', { name: 'Search' }).fill(importCode);
        await adminPage.keyboard.press('Enter');
        await adminPage.waitForLoadState('networkidle');

        const itemRow = adminPage.locator('.row', { hasText: importCode });
        await expect(itemRow).toBeVisible({ timeout: 10000 });
        await itemRow.getByTitle('Import', { exact: true }).click();

        await expect(adminPage).toHaveURL(/\/admin\/data-transfer\/imports\/import/);
        await waitForAppReady(adminPage);

        const importNowBtn = adminPage.getByRole('button', { name: 'Import Now' });
        await expect(importNowBtn).toBeVisible();
        await importNowBtn.click();

        await expect(adminPage.locator('.overflow-hidden.box-shadow').getByText(/Job queued|Queued|Processing|Completed/i).first()).toBeVisible({ timeout: 20000 });
    });

    test('Delete Locale Import', async ({ adminPage }) => {
        await navigateTo(adminPage, 'imports');
        await adminPage.getByRole('textbox', { name: 'Search' }).fill(importCode);
        await adminPage.keyboard.press('Enter');
        await adminPage.waitForLoadState('networkidle');

        const itemRow = adminPage.locator('.row', { hasText: importCode });
        await expect(itemRow).toBeVisible({ timeout: 10000 });
        await itemRow.getByTitle('Delete', { exact: true }).click();
        await adminPage.getByRole('button', { name: 'Delete' }).click();

        await expect(adminPage.locator('#app').getByText(/Import deleted successfully/i)).toBeVisible();
    });
});
