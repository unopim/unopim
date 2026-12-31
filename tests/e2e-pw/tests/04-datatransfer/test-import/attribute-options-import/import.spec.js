const { test, expect } = require('../../../../utils/fixtures');
const { navigateTo, generateUid, submitDataGridSearch, clickSaveAndExpect, confirmDelete } = require('../../../../utils/helpers');
const path = require('path');

test('Create and delete an attribute options import', async ({ adminPage }) => {
    const importCode = `attribute-options-import-${generateUid()}`;
    const row = adminPage.locator('.row').filter({ has: adminPage.getByText(importCode, { exact: true }) });

    async function findImport() {
        await navigateTo(adminPage, 'imports');
        await submitDataGridSearch(adminPage, adminPage.getByRole('textbox', { name: 'Search' }), importCode);
    }

    await test.step('Create Attribute Options Import', async () => {
        await navigateTo(adminPage, 'imports');
        await adminPage.getByRole('link', { name: 'Create Import' }).click();
        await adminPage.getByRole('textbox', { name: 'Code' }).fill(importCode);
        await adminPage.locator('#import-type').locator('.multiselect__single, .multiselect__placeholder').first().click();
        await adminPage.getByRole('option', { name: 'Attribute Options' }).locator('span').first().click();
        const fileInput = adminPage.locator('input[type="file"][name="file"]');
        const assetPath = path.join(__dirname, '../../../../assets/attribute-options.csv');
        await fileInput.setInputFiles(assetPath);

        await clickSaveAndExpect(adminPage, 'Save changes', /Import created successfully/i);
    });

    await test.step('Delete Attribute Options Import', async () => {
        await findImport();
        await row.locator('span[title="Delete"]').click();
        await confirmDelete(adminPage);

        await expect(adminPage.locator('#app').getByText(/Import deleted successfully/i)).toBeVisible();
        await expect(row).toHaveCount(0);
    });
});
