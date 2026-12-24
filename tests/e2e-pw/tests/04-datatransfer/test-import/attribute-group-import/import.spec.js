const { test, expect } = require('../../../../utils/fixtures');
const { navigateTo, generateUid, submitDataGridSearch, confirmDelete } = require('../../../../utils/helpers');
const path = require('path');

test('Create and delete an attribute group import', async ({ adminPage }) => {
    const importCode = `attribute-group-import-${generateUid()}`;

    await test.step('Create Attribute Group Import', async () => {
        await navigateTo(adminPage, 'imports');
        await adminPage.getByRole('link', { name: 'Create Import' }).click();

        await adminPage.getByRole('textbox', { name: 'Code' }).fill(importCode);

        await adminPage.locator('#import-type').locator('.multiselect__single, .multiselect__placeholder').first().click();
        await adminPage.getByRole('option', { name: 'Attribute Groups' }).locator('span').first().click();

        const fileInput = adminPage.locator('input[type="file"][name="file"]');
        const assetPath = path.join(__dirname, '../../../../assets/attribute-groups.csv');
        await fileInput.setInputFiles(assetPath);

        await adminPage.getByRole('button', { name: 'Save changes' }).click();
        await expect(adminPage.locator('#app').getByText(/Import created successfully/i)).toBeVisible({ timeout: 15000 });
    });

    await test.step('Delete Attribute Group Import', async () => {
        await navigateTo(adminPage, 'imports');
        await submitDataGridSearch(adminPage, adminPage.getByRole('textbox', { name: 'Search' }), importCode);

        const row = adminPage.locator('.row').filter({ has: adminPage.getByText(importCode, { exact: true }) });
        await row.locator('span[title="Delete"]').click();
        await confirmDelete(adminPage);

        await expect(adminPage.locator('#app').getByText(/Import deleted successfully/i)).toBeVisible();
        await expect(row).toHaveCount(0);
    });
});
