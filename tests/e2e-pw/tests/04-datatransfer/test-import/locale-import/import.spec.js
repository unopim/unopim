const { test, expect } = require('../../../../utils/fixtures');
const { navigateTo, generateUid, submitDataGridSearch, clickSaveAndExpect, confirmDelete } = require('../../../../utils/helpers');
const path = require('path');

test('Create, run and delete a locale import', async ({ adminPage }) => {
    const importCode = `locale-import-${generateUid()}`;
    const row = adminPage.locator('.row').filter({ has: adminPage.getByText(importCode, { exact: true }) });

    async function findImport() {
        await navigateTo(adminPage, 'imports');
        await submitDataGridSearch(adminPage, adminPage.getByRole('textbox', { name: 'Search' }), importCode);
    }

    await test.step('Create Locale Import', async () => {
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

    await test.step('Run Locale Import', async () => {
        await findImport();
        await row.locator('span[title="Import"]').click();
        await expect(adminPage).toHaveURL(/\/admin\/data-transfer\/imports\/import/);

        const importNowBtn = adminPage.getByRole('button', { name: 'Import Now' });
        await expect(importNowBtn).toBeVisible({ timeout: 5000 });
        await importNowBtn.click();

        await expect(adminPage.locator('.overflow-hidden.box-shadow').getByText(/Job queued|Queued|Processing|Completed/i).first()).toBeVisible({ timeout: 20000 });
    });

    await test.step('Delete Locale Import', async () => {
        await findImport();
        await row.locator('span[title="Delete"]').click();
        await confirmDelete(adminPage);

        await expect(adminPage.locator('#app').getByText(/Import deleted successfully/i)).toBeVisible();
        await expect(row).toHaveCount(0);
    });
});
